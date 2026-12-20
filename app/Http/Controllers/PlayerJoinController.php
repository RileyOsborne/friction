<?php

namespace App\Http\Controllers;

use App\Events\PlayerJoinedGame;
use App\Events\PlayerLeftGame;
use App\Models\Game;
use App\Models\Player;
use App\Models\PlayerSession;
use App\Models\TeamMember;
use App\Services\GameStateMachine;
use App\Services\PlayerConnectionService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PlayerJoinController extends Controller
{
    public function __construct(
        private PlayerConnectionService $connectionService
    ) {}

    public function index()
    {
        return view('player.join');
    }

    public function findGame(Request $request)
    {
        $validated = $request->validate([
            'join_code' => 'required|string|size:6',
        ]);

        $game = Game::where('join_code', strtoupper($validated['join_code']))
            ->whereIn('status', ['draft', 'ready', 'playing'])
            ->first();

        if (!$game) {
            return back()->withErrors(['join_code' => 'Game not found or no longer accepting players.']);
        }

        // Entering a code manually on /join lets the user pick/switch seats without auto-bouncing
        session()->flash('allow_seat_switch', true);
        return redirect()->route('player.select', ['game' => $game->join_code]);
    }

    public function selectPlayer(Request $request, Game $game)
    {
        if ($game->status === 'completed') {
            return redirect()->route('player.join')
                ->withErrors(['join_code' => 'This game has already ended.']);
        }

        $switching = $request->boolean('switch') || session()->pull('allow_seat_switch', false);
        $joinLocked = $game->isJoinLocked();
        $canRegister = !$joinLocked;

        if ($game->isTeamMode()) {
            if (!$switching) {
                $memberToken = session('team_member_token') ?? session('player_token');
                if ($memberToken) {
                    $existingMember = TeamMember::where('session_token', $memberToken)
                        ->where('game_id', $game->id)
                        ->whereNull('removed_at')
                        ->first();

                    if ($existingMember) {
                        $existingMember->update(['last_seen_at' => now()]);
                        session([
                            'team_member_token' => $existingMember->session_token,
                            'team_member_id' => $existingMember->id,
                            'player_id' => $existingMember->player_id,
                        ]);
                        return redirect()->route('player.play', $game);
                    }
                }
            }

            $teams = $game->players()
                ->whereNull('removed_at')
                ->orderBy('position')
                ->withCount(['teamMembers as active_members_count' => fn ($q) => $q->whereNull('removed_at')])
                ->get();

            $allActiveMembers = $game->teamMembers()
                ->whereNull('removed_at')
                ->with('team')
                ->orderBy('created_at')
                ->get();

            $claimableMembers = $allActiveMembers->filter(fn ($m) => !$m->isConnected())->values();
            $connectedMembers = $allActiveMembers->filter(fn ($m) => $m->isConnected())->values();

            $availablePlayers = collect();
            $disconnectedPlayers = collect();
            $connectedPlayers = collect();
            $isGameFull = $joinLocked && $claimableMembers->isEmpty();

            return view('player.select', compact(
                'game',
                'teams',
                'claimableMembers',
                'connectedMembers',
                'availablePlayers',
                'disconnectedPlayers',
                'connectedPlayers',
                'canRegister',
                'isGameFull'
            ));
        }

        // Solo / Blind Mode: auto-resume existing session unless explicitly switching
        if (!$switching) {
            $token = session('player_token') ?? session('team_member_token');
            if ($token) {
                $existingSession = PlayerSession::where('session_token', $token)
                    ->where('game_id', $game->id)
                    ->first();

                if ($existingSession && $existingSession->player && !$existingSession->player->isRemoved()) {
                    $this->connectionService->heartbeat($token);
                    session([
                        'player_token' => $existingSession->session_token,
                        'player_id' => $existingSession->player_id,
                    ]);
                    return redirect()->route('player.play', $game);
                }
            }
        }

        // Get players available to claim (GM-created, unclaimed)
        $availablePlayers = $this->connectionService->getAvailableToClaim($game);

        // Get disconnected players who can reconnect
        $disconnectedPlayers = $this->connectionService->getDisconnectedPlayers($game);

        // Currently connected active players (available to take over / switch devices mid-game)
        $connectedPlayers = $game->players()
            ->whereNull('removed_at')
            ->orderBy('position')
            ->get()
            ->filter(fn ($p) => $p->isConnected())
            ->values();

        $teams = collect();
        $claimableMembers = collect();
        $connectedMembers = collect();
        $isGameFull = $joinLocked && $availablePlayers->isEmpty() && $disconnectedPlayers->isEmpty();

        return view('player.select', compact(
            'game',
            'teams',
            'claimableMembers',
            'connectedMembers',
            'availablePlayers',
            'disconnectedPlayers',
            'connectedPlayers',
            'canRegister',
            'isGameFull'
        ));
    }

    public function claimPlayer(Request $request, Game $game)
    {
        if ($game->status === 'completed') {
            return redirect()->route('player.join')
                ->withErrors(['join_code' => 'This game has already ended.']);
        }

        if ($game->isTeamMode() && $request->filled('team_member_id')) {
            $validated = $request->validate([
                'team_member_id' => 'required|exists:team_members,id',
            ]);

            $member = TeamMember::where('id', $validated['team_member_id'])
                ->where('game_id', $game->id)
                ->whereNull('removed_at')
                ->firstOrFail();

            $token = Str::random(64);
            $member->update([
                'session_token' => $token,
                'last_seen_at' => now(),
                'user_agent' => $request->userAgent(),
            ]);

            session()->forget('player_token');
            session([
                'team_member_token' => $token,
                'team_member_id' => $member->id,
                'player_id' => $member->player_id,
            ]);

            if ($member->team) {
                safe_broadcast(new PlayerJoinedGame($game, $member->team));
            }
            (new GameStateMachine($game))->broadcast();

            return redirect()->route('player.play', $game);
        }

        $validated = $request->validate([
            'player_id' => 'required|exists:players,id',
        ]);

        $player = Player::findOrFail($validated['player_id']);

        if ($player->game_id !== $game->id) {
            abort(403, 'Player does not belong to this game.');
        }

        // Verify player is still available to claim
        if (!$player->isAvailableToClaim()) {
            return back()->withErrors(['player_id' => 'This player is no longer available.']);
        }

        // Create session
        $sessionToken = $this->connectionService->createSession($player, $game, $request->userAgent());

        // Store token in session
        session(['player_token' => $sessionToken, 'player_id' => $player->id]);

        // Broadcast player joined
        safe_broadcast(new PlayerJoinedGame($game, $player));

        return redirect()->route('player.play', $game);
    }

    public function reconnectPlayer(Request $request, Game $game)
    {
        if ($game->status === 'completed') {
            return redirect()->route('player.join')
                ->withErrors(['join_code' => 'This game has already ended.']);
        }

        $validated = $request->validate([
            'player_id' => 'required|exists:players,id',
        ]);

        $player = Player::findOrFail($validated['player_id']);

        if ($player->game_id !== $game->id) {
            abort(403, 'Player does not belong to this game.');
        }

        // Reconnect to existing player
        $sessionToken = $this->connectionService->reconnectPlayer(
            $player,
            $game,
            $request->userAgent()
        );

        session(['player_token' => $sessionToken, 'player_id' => $player->id]);
        safe_broadcast(new PlayerJoinedGame($game, $player));

        return redirect()->route('player.play', $game);
    }

    public function registerPlayer(Request $request, Game $game)
    {
        if ($game->isJoinLocked()) {
            return redirect()->route('player.join')
                ->withErrors(['join_code' => 'This game has already started and is no longer accepting players.']);
        }

        if ($game->isTeamMode()) {
            $validated = $request->validate([
                'name' => 'required|string|max:60',
                'team_id' => 'nullable|string',
            ]);

            $name = trim($validated['name']);
            $requestedTeamId = $validated['team_id'] ?? '__auto__';

            $activeTeams = $game->players()
                ->whereNull('removed_at')
                ->orderBy('position')
                ->withCount(['teamMembers as active_members_count' => fn ($q) => $q->whereNull('removed_at')])
                ->get();

            $selectedTeam = null;
            if ($requestedTeamId && $requestedTeamId !== '__auto__') {
                $selectedTeam = $activeTeams->firstWhere('id', $requestedTeamId);
            }

            if (!$selectedTeam && $activeTeams->isNotEmpty()) {
                // Auto-assign to the team with the fewest active members
                $selectedTeam = $activeTeams
                    ->sortBy(fn ($t) => sprintf('%04d-%04d', $t->active_members_count ?? 0, $t->position))
                    ->first();
            }

            $existingMember = $game->teamMembers()
                ->whereNull('removed_at')
                ->get()
                ->first(fn ($m) => mb_strtolower(trim($m->name)) === mb_strtolower($name));

            $token = Str::random(64);

            if ($existingMember) {
                $targetTeamId = ($requestedTeamId && $requestedTeamId !== '__auto__' && $selectedTeam)
                    ? $selectedTeam->id
                    : ($existingMember->player_id ?: $selectedTeam?->id);

                $existingMember->update([
                    'player_id' => $targetTeamId,
                    'session_token' => $token,
                    'last_seen_at' => now(),
                    'user_agent' => $request->userAgent(),
                ]);
                $member = $existingMember;
                $team = $targetTeamId ? ($activeTeams->firstWhere('id', $targetTeamId) ?? $selectedTeam) : null;
            } else {
                $member = $game->teamMembers()->create([
                    'player_id' => $selectedTeam?->id,
                    'name' => $name,
                    'session_token' => $token,
                    'last_seen_at' => now(),
                    'user_agent' => $request->userAgent(),
                ]);
                $team = $selectedTeam;
            }

            session()->forget('player_token');
            session([
                'team_member_token' => $member->session_token,
                'team_member_id' => $member->id,
                'player_id' => $team?->id,
            ]);

            if ($team) {
                safe_broadcast(new PlayerJoinedGame($game, $team));
            }
            (new GameStateMachine($game))->broadcast();

            return redirect()->route('player.play', $game);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'color' => 'nullable|string|max:7',
        ]);

        $name = trim($validated['name']);

        // Check if a player with this name already exists in the game
        $existingPlayer = $this->connectionService->findPlayerByName($game, $name);

        if ($existingPlayer) {
            // Reconnect to existing player
            $sessionToken = $this->connectionService->reconnectPlayer(
                $existingPlayer,
                $game,
                $request->userAgent()
            );

            session(['player_token' => $sessionToken, 'player_id' => $existingPlayer->id]);
            safe_broadcast(new PlayerJoinedGame($game, $existingPlayer));

            return redirect()->route('player.play', $game);
        }

        // Create new player
        $position = $game->players()->max('position') + 1;

        // Use selected color or fall back to position-based color
        $colors = ['#EF4444', '#F97316', '#EAB308', '#22C55E', '#06B6D4', '#3B82F6', '#8B5CF6', '#EC4899'];
        $color = $validated['color'] ?? $colors[($position - 1) % count($colors)];

        $player = $game->players()->create([
            'name' => $name,
            'color' => $color,
            'position' => $position,
            'total_score' => 0,
            'double_used' => false,
        ]);

        // Update game player count
        $game->update(['player_count' => $game->players()->count()]);

        // Create session
        $sessionToken = $this->connectionService->createSession($player, $game, $request->userAgent());

        session(['player_token' => $sessionToken, 'player_id' => $player->id]);
        safe_broadcast(new PlayerJoinedGame($game, $player));

        return redirect()->route('player.play', $game);
    }

    /**
     * Heartbeat endpoint - called by player view polling.
     */
    public function heartbeat(Request $request)
    {
        $token = $request->input('token') ?? session('team_member_token') ?? session('player_token');

        if ($token) {
            $member = TeamMember::where('session_token', $token)->first();
            if ($member) {
                $member->update(['last_seen_at' => now()]);
                return response()->json(['ok' => true]);
            }

            $this->connectionService->heartbeat($token);
        }

        return response()->json(['ok' => true]);
    }

    /**
     * Disconnect endpoint - called on page unload (best effort).
     * Broadcasts immediately for responsive UI, with heartbeat timeout as fallback.
     */
    public function disconnect(Request $request)
    {
        // Try to get token from request body or session
        $data = json_decode($request->getContent(), true);
        $token = $data['token'] ?? $request->input('token') ?? session('team_member_token') ?? session('player_token');

        if ($token) {
            $member = TeamMember::where('session_token', $token)->first();
            if ($member) {
                $member->update(['last_seen_at' => now()->subSeconds(PlayerConnectionService::TIMEOUT_SECONDS)]);
                if ($member->team && $member->game) {
                    safe_broadcast(new PlayerLeftGame($member->game, $member->team));
                }
                return response()->json(['ok' => true]);
            }

            $session = PlayerSession::where('session_token', $token)->first();

            if ($session) {
                // Mark as disconnected using the same timeout as PlayerConnectionService
                $session->update(['last_seen_at' => now()->subSeconds(PlayerConnectionService::TIMEOUT_SECONDS)]);

                // Broadcast disconnect for immediate UI update
                $player = $session->player;
                $game = $session->game;

                if ($player && $game) {
                    safe_broadcast(new PlayerLeftGame($game, $player));
                }
            }
        }

        return response()->json(['ok' => true]);
    }
}
