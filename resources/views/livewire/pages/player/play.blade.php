<?php

use App\Events\PlayerAnswerSubmitted;
use App\Models\Game;
use App\Models\Player;
use App\Models\PlayerAnswer;
use App\Models\PlayerSession;
use App\Models\RoundDouble;
use App\Models\TeamMember;
use App\Services\GameStateMachine;
use App\Services\PlayerConnectionService;
use App\Services\TeamHuddleService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Volt\Component;

new #[Layout('components.layouts.player')] class extends Component {
    public string $gameId = '';
    public ?string $playerId = null;
    public ?string $teamMemberId = null;
    public ?string $sessionToken = null;

    protected ?Game $game = null;
    protected ?Player $player = null;
    protected ?TeamMember $teamMember = null;

    // Solo / Blind answering
    public string $answerText = '';
    public bool $hasSubmitted = false;
    public ?string $submittedAnswer = null;
    public ?string $submitError = null;

    // Team Mode huddle inputs
    public string $pitchText = '';
    public string $pitchConfidence = 'confident';
    public ?string $huddleError = null;

    // State driven by broadcasts (single source of truth)
    public ?string $gameStatus = null;
    public ?int $currentRoundNumber = null;
    public ?string $roundStatus = null;
    public bool $timerRunning = false;
    public ?int $timerStartedAt = null;
    public int $thinkingTime = 60;
    public int $turnDuration = 0;
    public bool $showRules = false;

    // Turn tracking
    public ?string $currentTurnPlayerId = null;
    public ?string $currentTurnPlayerName = null;
    public ?string $currentTurnPlayerColor = null;
    public ?int $currentTurnIndex = null;
    public ?string $timerMode = null; // 'countdown' or 'none'
    public bool $allAnswered = false;

    // Track the active round to prevent clearing input during polls
    public ?string $activeRoundId = null;

    // Track if we were ever in an active game (to detect resets)
    public bool $wasInActiveGame = false;

    // Track if the game has been deleted
    public bool $gameDeleted = false;

    public function mount(Game $game): void
    {
        $this->game = $game;
        $this->gameId = $game->id;

        if (!$this->resolveIdentity(redirectIfMissing: true)) {
            return;
        }

        // Send initial heartbeat
        if ($this->game->isTeamMode() && $this->teamMember && !$this->teamMember->isRemoved()) {
            $this->teamMember->update(['last_seen_at' => now()]);
        } elseif ($this->player && !$this->player->isRemoved() && $this->sessionToken) {
            app(PlayerConnectionService::class)->heartbeat($this->sessionToken);
        }

        $this->loadCurrentState();

        if ($this->game && ($currentRound = $this->game->currentRoundModel())) {
            $this->activeRoundId = $currentRound->id;
        }

        if ($this->game) {
            $hasPlayedBefore = $this->game->current_round > 0 ||
                $this->game->rounds()->whereHas('playerAnswers')->exists();
            $this->wasInActiveGame = $hasPlayedBefore;
        }
    }

    /**
     * Safely resolve Game + Player/TeamMember without throwing 404s when teams are cleared,
     * modes are switched, or the game is deleted.
     */
    private function resolveIdentity(bool $redirectIfMissing = false): bool
    {
        $this->game = Game::find($this->gameId);
        if (!$this->game) {
            $this->gameDeleted = true;
            $this->player = null;
            $this->teamMember = null;
            return false;
        }

        if ($this->game->isTeamMode()) {
            $candidateTokens = array_values(array_filter([
                session('team_member_token'),
                session('player_token'),
                $this->sessionToken,
            ]));

            $member = null;
            if (!empty($candidateTokens)) {
                $member = TeamMember::where('game_id', $this->game->id)
                    ->whereIn('session_token', $candidateTokens)
                    ->first();
            }

            if (!$member) {
                $candidateId = $this->teamMemberId ?? session('team_member_id');
                if ($candidateId) {
                    $member = TeamMember::where('game_id', $this->game->id)
                        ->where('id', $candidateId)
                        ->first();
                }
            }

            if (!$member) {
                $this->teamMember = null;
                $this->teamMemberId = null;
                $this->player = null;
                $this->playerId = null;
                session()->forget(['team_member_token', 'team_member_id', 'player_id']);

                if ($redirectIfMissing || (!$this->game->isJoinLocked() && $this->game->join_code)) {
                    $this->redirect(
                        $this->game->join_code
                            ? route('player.select', ['game' => $this->game->join_code])
                            : route('player.join')
                    );
                }
                return false;
            }

            $this->teamMember = $member;
            $this->teamMemberId = $member->id;
            $this->sessionToken = $member->session_token;
            $this->player = $member->player_id
                ? Player::where('game_id', $this->game->id)->find($member->player_id)
                : null;
            $this->playerId = $this->player?->id;

            session([
                'team_member_token' => $member->session_token,
                'team_member_id' => $member->id,
                'player_id' => $this->playerId,
            ]);

            return true;
        }

        // Classic / Blind Solo mode
        $this->teamMember = null;
        $this->teamMemberId = null;

        $candidateTokens = array_values(array_filter([
            session('player_token'),
            session('team_member_token'),
            $this->sessionToken,
        ]));

        $player = null;
        $matchedToken = null;

        if (!empty($candidateTokens)) {
            $ps = PlayerSession::where('game_id', $this->game->id)
                ->whereIn('session_token', $candidateTokens)
                ->first();
            if ($ps && $ps->player) {
                $player = $ps->player;
                $matchedToken = $ps->session_token;
            }
        }

        if (!$player) {
            $candidatePlayerId = $this->playerId ?? session('player_id');
            if ($candidatePlayerId) {
                $player = Player::where('game_id', $this->game->id)->find($candidatePlayerId);
            }
        }

        if (!$player) {
            $this->player = null;
            $this->playerId = null;
            session()->forget(['player_token', 'player_id']);

            if ($redirectIfMissing || (!$this->game->isJoinLocked() && $this->game->join_code)) {
                $this->redirect(
                    $this->game->join_code
                        ? route('player.select', ['game' => $this->game->join_code])
                        : route('player.join')
                );
            }
            return false;
        }

        $this->player = $player;
        $this->playerId = $player->id;
        if ($matchedToken) {
            $this->sessionToken = $matchedToken;
            session(['player_token' => $matchedToken, 'player_id' => $player->id]);
        } else {
            $this->sessionToken = $this->sessionToken ?? session('player_token');
            session(['player_id' => $player->id]);
        }

        return true;
    }

    public function isRemovedFromGame(): bool
    {
        if ($this->gameDeleted || !$this->game) {
            return false;
        }

        if ($this->game->isTeamMode()) {
            return ($this->teamMember && $this->teamMember->isRemoved())
                || ($this->player && $this->player->isRemoved());
        }

        return $this->player !== null && $this->player->isRemoved();
    }

    #[On('echo:game.{gameId},.game.deleted')]
    public function handleGameDeleted(array $data): void
    {
        $this->gameDeleted = true;
    }

    #[On('echo:game.{gameId},.team.huddle.updated')]
    public function handleTeamHuddleUpdated(array $data): void
    {
        if (!$this->resolveIdentity()) {
            return;
        }

        if ($this->player && ($data['teamId'] ?? null) === $this->player->id) {
            $this->loadCurrentState();
        }
    }

    #[On('echo:game.{gameId},.state.updated')]
    public function handleStateUpdate(array $data): void
    {
        $prevRound = $this->currentRoundNumber;
        $prevStatus = $this->roundStatus;
        $prevTurnPlayerId = $this->currentTurnPlayerId;

        // Update local state from broadcast (single source of truth)
        $this->gameStatus = $data['gameStatus'] ?? $this->gameStatus;
        $this->currentRoundNumber = $data['currentRound'] ?? $this->currentRoundNumber;
        $this->roundStatus = $data['roundStatus'] ?? $this->roundStatus;
        $this->timerRunning = $data['timerRunning'] ?? false;
        $this->timerStartedAt = $data['timerStartedAt'] ?? null;
        $this->thinkingTime = $data['thinkingTime'] ?? 60;
        $this->turnDuration = $data['turnDuration'] ?? 0;
        $this->showRules = $data['showRules'] ?? false;

        // Turn tracking
        $this->currentTurnPlayerId = $data['currentTurnPlayerId'] ?? null;
        $this->currentTurnPlayerName = $data['currentTurnPlayerName'] ?? null;
        $this->currentTurnPlayerColor = $data['currentTurnPlayerColor'] ?? null;
        $this->currentTurnIndex = $data['currentTurnIndex'] ?? null;
        $this->timerMode = $data['timerMode'] ?? null;
        $this->allAnswered = $data['allAnswered'] ?? false;

        if ($prevRound !== $this->currentRoundNumber || $prevStatus !== $this->roundStatus || $prevTurnPlayerId !== $this->currentTurnPlayerId) {
            $this->submitError = null;
            $this->huddleError = null;
        }

        if ($this->gameStatus === 'playing') {
            $this->wasInActiveGame = true;
        }

        if (!$this->resolveIdentity()) {
            return;
        }
        $this->checkSubmissionState();
    }

    public function loadCurrentState(): void
    {
        if (!$this->resolveIdentity()) {
            return;
        }

        $stateMachine = $this->getStateMachine();
        $currentRound = $this->game->currentRoundModel();

        // Auto-advance if countdown has expired
        if ($currentRound && $currentRound->status === 'collecting' && $this->game->timer_running) {
            if ($stateMachine->checkAndHandleTimeout()) {
                if (!$this->resolveIdentity()) {
                    return;
                }
                $currentRound = $this->game->currentRoundModel();
            }
        }

        // Initialize state from database
        $this->gameStatus = $this->game->status;
        $this->currentRoundNumber = $this->game->current_round;
        $this->showRules = (bool) $this->game->show_rules;
        $this->timerRunning = (bool) $this->game->timer_running;
        $this->timerStartedAt = $this->game->timer_started_at?->timestamp;
        $this->thinkingTime = (int) ($this->game->thinking_time ?? 60);

        if ($this->gameStatus === 'playing') {
            $this->wasInActiveGame = true;
        }

        $this->roundStatus = $currentRound?->status;

        // Sync live turn tracking from the state machine so polls & reloads stay authoritative
        $turnInfo = $stateMachine->getCurrentTurnInfo();
        $this->currentTurnPlayerId = $turnInfo['currentPlayer']?->id;
        $this->currentTurnPlayerName = $turnInfo['currentPlayer']?->name;
        $this->currentTurnPlayerColor = $turnInfo['currentPlayer']?->color;
        $this->currentTurnIndex = $turnInfo['currentTurnIndex'];
        $this->timerMode = $turnInfo['timerMode'];
        $this->turnDuration = (int) ($turnInfo['turnDuration'] ?? 0);
        $this->allAnswered = $turnInfo['allAnswered'];

        if (!$this->isRemovedFromGame() && $this->player) {
            $this->checkSubmissionState();
        }
    }

    public function checkTimeout(): void
    {
        $this->loadCurrentState();
    }

    private function checkSubmissionState(): void
    {
        $currentRound = $this->game->currentRoundModel();

        if ($currentRound && $this->player) {
            $existingAnswer = PlayerAnswer::where('round_id', $currentRound->id)
                ->where('player_id', $this->player->id)
                ->first();

            if ($existingAnswer) {
                $this->hasSubmitted = true;
                // Always display the player's exact raw entry so canonical list text never leaks a match
                $this->submittedAnswer = $existingAnswer->input_text
                    ?? $existingAnswer->answer?->display_text
                    ?? $existingAnswer->answer?->text;

                $this->activeRoundId = $currentRound->id;
            } else {
                $this->hasSubmitted = false;
                $this->submittedAnswer = null;

                // Only clear inputs if we just moved to a new round
                if ($this->activeRoundId !== $currentRound->id) {
                    $this->answerText = '';
                    $this->pitchText = '';
                    $this->pitchConfidence = 'confident';
                    $this->activeRoundId = $currentRound->id;
                }
            }
        } else {
            $this->hasSubmitted = false;
            $this->submittedAnswer = null;
            $this->activeRoundId = null;
        }
    }

    /**
     * Solo / Blind: Toggle or explicitly set 2x Double during Intro (locked once Collecting begins).
     */
    public function toggleIntroDouble(): void
    {
        if (!$this->resolveIdentity() || $this->game->isTeamMode() || !$this->player || $this->isRemovedFromGame()) {
            return;
        }

        $stateMachine = $this->getStateMachine();
        $stateMachine->toggleRoundDouble($this->player->id);
        $stateMachine->broadcast();
        $this->loadCurrentState();
    }

    public function setIntroDouble(bool $enable): void
    {
        if (!$this->resolveIdentity() || $this->game->isTeamMode() || !$this->player || $this->isRemovedFromGame()) {
            return;
        }

        $currentRound = $this->game->currentRoundModel();
        if (!$currentRound || $currentRound->status !== 'intro') {
            return;
        }

        $stateMachine = $this->getStateMachine();
        $currentlyArmed = $stateMachine->hasRoundDouble($currentRound, $this->player->id);
        if ($currentlyArmed !== $enable) {
            $stateMachine->toggleRoundDouble($this->player->id);
            $stateMachine->broadcast();
            $this->loadCurrentState();
        }
    }

    /**
     * Team Mode: Set private Round Confidence during Intro.
     */
    public function setRoundConfidence(string $level): void
    {
        if (!$this->resolveIdentity() || !$this->game->isTeamMode() || !$this->teamMember || $this->isRemovedFromGame()) {
            return;
        }

        $currentRound = $this->game->currentRoundModel();
        if (!$currentRound || $currentRound->status !== 'intro') {
            return;
        }

        app(TeamHuddleService::class)->updateIntroSignal(
            $this->game,
            $currentRound,
            $this->teamMember,
            $level,
            null
        );
    }

    /**
     * Team Mode: Toggle or explicitly set this teammate's vote for 2x Double during Intro.
     */
    public function toggleTeamDoubleVote(): void
    {
        if (!$this->resolveIdentity() || !$this->game->isTeamMode() || !$this->teamMember || !$this->player || $this->isRemovedFromGame()) {
            return;
        }

        $currentRound = $this->game->currentRoundModel();
        if (!$currentRound || $currentRound->status !== 'intro' || !$this->player->canUseDouble()) {
            return;
        }

        $huddle = app(TeamHuddleService::class);
        $state = $huddle->getHuddleState($this->getStateMachine(), $currentRound, $this->player, $this->teamMember);
        $this->setTeamDoubleVote(!($state['doubleVotes']['mine'] ?? false));
    }

    public function setTeamDoubleVote(bool $vote): void
    {
        if (!$this->resolveIdentity() || !$this->game->isTeamMode() || !$this->teamMember || !$this->player || $this->isRemovedFromGame()) {
            return;
        }

        $currentRound = $this->game->currentRoundModel();
        if (!$currentRound || $currentRound->status !== 'intro' || !$this->player->canUseDouble()) {
            return;
        }

        app(TeamHuddleService::class)->updateIntroSignal(
            $this->game,
            $currentRound,
            $this->teamMember,
            null,
            $vote
        );

        // Broadcast game state so GM Intro view immediately sees team 2x lock status
        $this->getStateMachine()->broadcast();
    }

    /**
     * Team Mode: Pitch a new answer suggestion (auto-votes for it).
     */
    public function pitchAnswer(): void
    {
        $this->huddleError = null;

        if (!$this->resolveIdentity() || !$this->game->isTeamMode() || !$this->teamMember || $this->isRemovedFromGame()) {
            return;
        }

        $currentRound = $this->game->currentRoundModel();
        if (!$currentRound || $currentRound->status !== 'collecting') {
            return;
        }

        $result = app(TeamHuddleService::class)->pitchSuggestion(
            $this->getStateMachine(),
            $currentRound,
            $this->teamMember,
            $this->pitchText,
            $this->pitchConfidence
        );

        if (!$result['ok']) {
            $this->loadCurrentState();
            $this->huddleError = $result['error'];
            return;
        }

        $this->pitchText = '';
        $this->huddleError = null;
        $this->loadCurrentState();
    }

    /**
     * Team Mode: Cast or switch vote to an existing suggestion.
     */
    public function voteForSuggestion(string $suggestionId): void
    {
        $this->huddleError = null;

        if (!$this->resolveIdentity() || !$this->game->isTeamMode() || !$this->teamMember || $this->isRemovedFromGame()) {
            return;
        }

        $currentRound = $this->game->currentRoundModel();
        if (!$currentRound || $currentRound->status !== 'collecting') {
            return;
        }

        $result = app(TeamHuddleService::class)->voteSuggestion(
            $this->getStateMachine(),
            $currentRound,
            $this->teamMember,
            $suggestionId
        );

        if (!$result['ok']) {
            $this->loadCurrentState();
            $this->huddleError = $result['error'];
            return;
        }

        $this->loadCurrentState();
    }

    /**
     * Team Mode: Toggle teammate's "Ready to Vote" signal during Phase 1 (Pitching).
     */
    public function toggleReadyToVote(): void
    {
        if (!$this->resolveIdentity() || !$this->game->isTeamMode() || !$this->teamMember || $this->isRemovedFromGame()) {
            return;
        }

        $currentRound = $this->game->currentRoundModel();
        if (!$currentRound || $currentRound->status !== 'collecting') {
            return;
        }

        app(TeamHuddleService::class)->toggleReadyToVote($this->game, $currentRound, $this->teamMember);
        $this->loadCurrentState();
    }

    /**
     * Team Mode: Clear this teammate's ranked-choice ballot so they can re-rank cleanly.
     */
    public function clearMyBallot(): void
    {
        if (!$this->resolveIdentity() || !$this->game->isTeamMode() || !$this->teamMember || $this->isRemovedFromGame()) {
            return;
        }

        $currentRound = $this->game->currentRoundModel();
        if (!$currentRound || $currentRound->status !== 'collecting') {
            return;
        }

        app(TeamHuddleService::class)->clearBallot($this->game, $currentRound, $this->teamMember);
        $this->loadCurrentState();
    }

    /**
     * Team Mode: Lock in a suggestion that already hit majority before the team's turn started.
     */
    public function lockMajoritySuggestion(string $suggestionId): void
    {
        $this->huddleError = null;

        if (!$this->resolveIdentity() || !$this->game->isTeamMode() || !$this->teamMember || !$this->player || $this->isRemovedFromGame()) {
            return;
        }

        $currentRound = $this->game->currentRoundModel();
        if (!$currentRound || $currentRound->status !== 'collecting') {
            return;
        }

        $suggestion = \App\Models\TeamSuggestion::where('id', $suggestionId)
            ->where('round_id', $currentRound->id)
            ->where('player_id', $this->player->id)
            ->first();

        if (!$suggestion) {
            return;
        }

        $locked = app(TeamHuddleService::class)->tryLockMajorityOnTurn(
            $this->getStateMachine(),
            $currentRound,
            $this->player,
            $suggestion
        );

        if (!$locked) {
            $this->huddleError = 'Could not lock this answer right now (check if it was taken or still needs votes).';
        }

        $this->loadCurrentState();
    }

    /**
     * Solo / Blind: Submit answer directly.
     */
    public function submitAnswer(): void
    {
        $this->submitError = null;

        if (!$this->resolveIdentity() || $this->game->isTeamMode() || $this->hasSubmitted || !$this->player) {
            return;
        }

        $answerToSubmit = trim($this->answerText);
        if ($answerToSubmit === '') {
            $this->submitError = 'Type an answer before locking in.';
            return;
        }

        try {
            $stateMachine = $this->getStateMachine();
            $currentRound = $stateMachine->getCurrentRound();
            if (!$currentRound || $currentRound->status !== 'collecting') {
                return;
            }

            // Classic mode enforces strict turn order and unique answers
            if (!$this->game->isBlindMode()) {
                $turnInfo = $stateMachine->getCurrentTurnInfo();
                if ($turnInfo['currentPlayer'] && $turnInfo['currentPlayer']->id !== $this->player->id) {
                    $this->currentTurnPlayerId = $turnInfo['currentPlayer']->id;
                    $this->currentTurnPlayerName = $turnInfo['currentPlayer']->name;
                    $this->currentTurnPlayerColor = $turnInfo['currentPlayer']->color;
                    $this->currentTurnIndex = $turnInfo['currentTurnIndex'];
                    $this->timerMode = $turnInfo['timerMode'];
                    $this->turnDuration = (int) ($turnInfo['turnDuration'] ?? 0);
                    return;
                }
            }

            if (!$this->game->allowsDuplicates() && $stateMachine->isDuplicateSubmission($currentRound, $answerToSubmit, $this->player->id)) {
                $freshSeconds = $stateMachine->refreshTurnTimerOnDuplicate();
                $this->loadCurrentState();
                $this->submitError = $freshSeconds > 0
                    ? "That answer was already taken — you have a fresh {$freshSeconds}s to enter a new answer!"
                    : 'That answer was already taken — enter a new answer!';
                return;
            }

            // 2x Double is strictly determined by Intro-phase lock-in (null lets state machine check round_doubles)
            $wasDoubled = $stateMachine->hasRoundDouble($currentRound, $this->player->id)
                && $this->player->canUseDouble();

            $stateMachine->submitPlayerAnswer(
                $this->player->id,
                $answerToSubmit,
                null
            );
            $stateMachine->broadcast();

            safe_broadcast(new PlayerAnswerSubmitted(
                $this->game,
                $this->player,
                $answerToSubmit,
                $wasDoubled
            ));

            $this->submittedAnswer = $answerToSubmit;
            $this->hasSubmitted = true;
            $this->answerText = '';
            $this->submitError = null;

            $this->loadCurrentState();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Player submission failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
        }
    }

    private function getStateMachine(): GameStateMachine
    {
        return new GameStateMachine($this->game);
    }

    public function getTitle(): string
    {
        return $this->game?->name ?? 'Friction';
    }

    public function with(): array
    {
        if (!$this->game) {
            $this->resolveIdentity();
        }

        if ($this->gameDeleted || !$this->game) {
            return [
                'game' => null,
                'player' => null,
                'teamMember' => null,
                'currentRound' => null,
                'turnOrder' => [],
                'myTurnPosition' => null,
                'activePlayers' => collect(),
                'submittedPlayerIds' => [],
                'timedOutPlayerIds' => [],
                'myAnswerWasDoubled' => false,
                'hasIntroDouble' => false,
                'displayedScore' => 0,
                'isMyTurn' => false,
                'isTeamMode' => false,
                'isBlindMode' => false,
                'isRemoved' => false,
                'huddleState' => null,
            ];
        }

        $this->game->load(['players' => fn ($q) => $q->orderBy('position')->withCount(['teamMembers as active_members_count' => fn ($mq) => $mq->whereNull('removed_at')])]);
        $currentRound = $this->game->currentRoundModel();
        $turnOrder = $this->game->getTurnOrderForRound($this->game->current_round);

        $isTeamMode = $this->game->isTeamMode();
        $isBlindMode = $this->game->isBlindMode();
        $removed = $this->isRemovedFromGame();

        $myTurnPosition = null;
        if ($this->player) {
            foreach ($turnOrder as $index => $p) {
                if ($p->id === $this->player->id) {
                    $myTurnPosition = $index + 1;
                    break;
                }
            }
        }

        $connectionService = app(PlayerConnectionService::class);
        $activePlayers = $isTeamMode
            ? $this->game->players->filter(fn ($p) => $p->isActive())->values()
            : $connectionService->getActivePlayers($this->game);

        $submittedPlayerIds = [];
        $timedOutPlayerIds = [];
        $myAnswerWasDoubled = false;
        $hasIntroDouble = false;

        if ($currentRound && $this->player) {
            $roundAnswers = PlayerAnswer::where('round_id', $currentRound->id)->get(['player_id', 'was_doubled', 'input_text']);
            $submittedPlayerIds = $roundAnswers->pluck('player_id')->all();
            $timedOutPlayerIds = $roundAnswers
                ->filter(fn ($a) => $a->input_text === null || trim((string) $a->input_text) === '' || $a->input_text === 'Timed Out')
                ->pluck('player_id')
                ->all();
            $mine = $roundAnswers->firstWhere('player_id', $this->player->id);
            $myAnswerWasDoubled = (bool) ($mine?->was_doubled ?? false);

            $hasIntroDouble = RoundDouble::where('round_id', $currentRound->id)
                ->where('player_id', $this->player->id)
                ->exists();
        }

        $isMyTurn = $isBlindMode
            ? (!$this->hasSubmitted && !$this->allAnswered)
            : (bool) ($this->player && $this->currentTurnPlayerId && $this->currentTurnPlayerId === $this->player->id);

        // Team huddle state (Intro + Collecting)
        $huddleState = null;
        if ($isTeamMode && $currentRound && $this->player && $this->teamMember && !$removed) {
            $huddleState = app(TeamHuddleService::class)->getHuddleState(
                $this->getStateMachine(),
                $currentRound,
                $this->player,
                $this->teamMember
            );
        }

        // Prevent spoiling the player's current-round score before the Scoring phase
        $displayedScore = (int) ($this->player?->total_score ?? 0);
        if ($this->player && $currentRound && in_array($this->roundStatus, ['intro', 'collecting', 'revealing', 'friction'], true)) {
            $displayedScore = (int) $this->player->playerAnswers()
                ->whereHas('round', fn ($q) => $q->where('game_id', $this->game->id)->where('id', '!=', $currentRound->id))
                ->sum('points_awarded');
        }

        return [
            'game' => $this->game,
            'player' => $this->player,
            'teamMember' => $this->teamMember,
            'currentRound' => $currentRound,
            'turnOrder' => $turnOrder,
            'myTurnPosition' => $myTurnPosition,
            'activePlayers' => $activePlayers,
            'submittedPlayerIds' => $submittedPlayerIds,
            'timedOutPlayerIds' => $timedOutPlayerIds,
            'myAnswerWasDoubled' => $myAnswerWasDoubled,
            'hasIntroDouble' => $hasIntroDouble,
            'displayedScore' => $displayedScore,
            'isMyTurn' => $isMyTurn,
            'isTeamMode' => $isTeamMode,
            'isBlindMode' => $isBlindMode,
            'isRemoved' => $removed,
            'huddleState' => $huddleState,
        ];
    }
}; ?>

<div class="min-h-screen flex flex-col text-white"
     @if(!$isRemoved && !$gameDeleted)
     wire:poll.2s="loadCurrentState"
     @endif
     x-data="{
        timerRunning: @entangle('timerRunning'),
        timerStartedAt: @entangle('timerStartedAt'),
        turnDuration: @entangle('turnDuration'),
        timerMode: @entangle('timerMode'),
        currentTurnPlayerId: @entangle('currentTurnPlayerId'),
        timerSeconds: 0,
        timeoutTriggeredKey: null,
        heartbeatInterval: null,
        timerInterval: null,
        isRemoved: {{ $isRemoved ? 'true' : 'false' }},

        init() {
            if (this.isRemoved) return;

            const sessionToken = '{{ $sessionToken }}';

            const sendHeartbeat = () => {
                fetch('/api/player/heartbeat', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ token: sessionToken })
                }).catch(() => {});
            };

            sendHeartbeat();
            this.heartbeatInterval = setInterval(sendHeartbeat, 5000);

            const sendDisconnect = () => {
                fetch('/api/player/disconnect', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ token: sessionToken }),
                    keepalive: true
                }).catch(() => {});
            };

            window.addEventListener('beforeunload', () => {
                clearInterval(this.heartbeatInterval);
                sendDisconnect();
            });

            window.addEventListener('pagehide', () => {
                clearInterval(this.heartbeatInterval);
                sendDisconnect();
            });

            document.addEventListener('visibilitychange', () => {
                if (document.visibilityState === 'hidden') {
                    clearInterval(this.heartbeatInterval);
                    this.heartbeatInterval = null;
                    sendDisconnect();
                } else if (document.visibilityState === 'visible') {
                    sendHeartbeat();
                    this.heartbeatInterval = setInterval(sendHeartbeat, 5000);
                    $wire.loadCurrentState();
                }
            });

            this.$watch('timerRunning', () => this.updateTimerLogic());
            this.$watch('timerMode', () => this.updateTimerLogic());
            this.$watch('timerStartedAt', () => this.updateTimerLogic());
            this.$watch('turnDuration', () => this.updateTimerLogic());
            this.$watch('currentTurnPlayerId', () => this.updateTimerLogic());

            this.updateTimerLogic();
        },

        updateTimerLogic() {
            clearInterval(this.timerInterval);

            if (!this.timerRunning || !this.timerStartedAt || this.timerMode !== 'countdown' || !this.turnDuration) {
                this.timerSeconds = 0;
                return;
            }

            this.updateCountdown();
            this.timerInterval = setInterval(() => this.updateCountdown(), 500);
        },

        updateCountdown() {
            if (this.timerStartedAt && this.turnDuration > 0) {
                const now = Math.floor(Date.now() / 1000);
                const elapsed = Math.max(0, now - this.timerStartedAt);
                this.timerSeconds = Math.max(0, this.turnDuration - elapsed);

                const turnKey = (this.currentTurnPlayerId || 'blind') + ':' + this.timerStartedAt;
                if (this.timerSeconds === 0 && this.timeoutTriggeredKey !== turnKey) {
                    this.timeoutTriggeredKey = turnKey;
                    $wire.checkTimeout();
                }
            }
        }
     }">
    <!-- Top Persistent Header -->
    <header class="h-14 md:h-16 bg-canvas/95 border-b border-white/10 px-4 sm:px-6 lg:px-8 sticky top-0 z-50">
        <div class="max-w-[76rem] mx-auto h-full flex items-center justify-between gap-3">
            <div class="flex items-center gap-2.5 min-w-0 flex-1">
                @if($player)
                    <span class="w-3 h-3 rounded-full shrink-0" style="background-color: {{ $player->color }}"></span>
                    <div class="min-w-0">
                        <span class="block text-sm md:text-base font-bold text-white truncate leading-tight">{{ $player->name }}</span>
                        @if($isTeamMode && $teamMember)
                            <span class="block text-[10px] text-slate-400 truncate leading-tight">{{ $teamMember->name }}</span>
                        @endif
                    </div>
                @elseif($teamMember)
                    <span class="text-sm font-bold text-slate-300 truncate">{{ $teamMember->name }}</span>
                @endif
            </div>

            <div class="shrink-0 flex items-center gap-2">
                <x-brand-logo size="text-xl md:text-2xl" />
                @if($game && $game->join_code)
                    <span class="fx-badge bg-surface-elev text-signal border border-white/15 !py-0.5 !px-2 !text-[11px]"
                          title="Game code">
                        {{ $game->join_code }}
                    </span>
                @endif
            </div>

            <div class="flex items-center justify-end gap-3 flex-1">
                <div class="text-right">
                    <div class="text-[9px] fx-tabular uppercase font-bold text-slate-500 leading-none mb-0.5">Pts</div>
                    <div class="fx-tabular text-base md:text-lg font-extrabold text-white leading-none">{{ $displayedScore }}</div>
                </div>
                @if($game && $player && $player->canUseDouble())
                    @php $doublesLeft = max(0, (int) $game->doubles_per_player - (int) $player->doubles_used_count); @endphp
                    <span class="fx-tabular bg-gold text-canvas px-2 py-0.5 rounded text-xs font-extrabold"
                          title="{{ $doublesLeft }} {{ \Illuminate\Support\Str::plural('double', $doublesLeft) }} left">
                        {{ $doublesLeft > 1 ? $doublesLeft . '× 2×' : '2×' }}
                    </span>
                @endif
            </div>
        </div>
    </header>

    <main class="flex-1 w-full max-w-[76rem] mx-auto px-4 sm:px-6 lg:px-8 py-5 md:py-8 flex flex-col md:justify-center">
        @if($gameDeleted || !$game)
            <div class="flex-1 flex flex-col items-center justify-center text-center py-8">
                <div class="fx-card p-6 sm:p-7 w-full max-w-sm space-y-4">
                    <span class="fx-badge bg-friction/15 text-friction border border-friction/40">Game Ended</span>
                    <h2 class="fx-display text-3xl text-white leading-none">Game No Longer Exists</h2>
                    <p class="text-sm text-slate-400">This game was deleted by the host.</p>
                    <a href="{{ route('player.join') }}" class="fx-btn fx-btn-primary w-full !py-3 !text-sm">
                        Join a New Game &rarr;
                    </a>
                </div>
            </div>

        @elseif($isRemoved)
            <div class="flex-1 flex flex-col items-center justify-center text-center py-8">
                <div class="fx-card p-6 w-full max-w-sm space-y-4">
                    <p class="fx-kicker !text-friction">Session Notice</p>
                    <h2 class="fx-display text-3xl text-white">You've Been Removed</h2>
                    <p class="text-sm text-slate-400">The Game Master moved you to the sideline.</p>
                    @if($game->join_code && !$game->isJoinLocked())
                        <a href="{{ route('player.select', ['game' => $game->join_code]) }}" class="fx-btn fx-btn-primary w-full !py-3">
                            Back to Game Lobby &rarr;
                        </a>
                    @else
                        <a href="{{ route('player.join') }}" class="fx-btn fx-btn-ghost w-full !py-3">
                            Join Another Game
                        </a>
                    @endif
                </div>
            </div>

        @elseif($isTeamMode && !$player)
            <div class="flex-1 flex flex-col items-center justify-center text-center py-8">
                <div class="fx-card p-6 w-full max-w-sm space-y-3">
                    <span class="fx-badge bg-gold/15 text-gold border border-gold/40">Waiting For Team</span>
                    <h2 class="fx-display text-3xl text-white">Hang Tight</h2>
                    <p class="text-sm text-slate-300">The Game Master is assigning you to a team...</p>
                </div>
            </div>

        @elseif($gameStatus === 'draft' || $gameStatus === 'ready')
            <!-- Lobby Waiting -->
            <div class="grid grid-cols-1 md:grid-cols-12 gap-4 md:gap-6 items-stretch">
                <div class="md:col-span-7 flex flex-col gap-4 md:gap-5">
                    <div class="fx-card p-6 md:p-10 text-center flex-1 flex flex-col items-center justify-center space-y-3">
                        <div class="flex flex-wrap items-center justify-center gap-2">
                            <span class="fx-badge bg-safe/10 text-safe border border-safe/35">● Connected</span>
                            @if($isTeamMode)
                                <span class="fx-badge bg-signal/15 text-signal border border-signal/35">Team Mode</span>
                            @elseif($isBlindMode)
                                <span class="fx-badge bg-gold/15 text-gold border border-gold/35">Blind Mode</span>
                            @endif
                            @if($wasInActiveGame)
                                <span class="fx-badge bg-gold/10 text-gold border border-gold/35">Match Restarted</span>
                            @endif
                            @if($game->join_code)
                                <span class="fx-badge bg-surface-elev text-slate-300 border border-white/10">{{ $game->join_code }}</span>
                            @endif
                        </div>
                        <h1 class="fx-display text-3xl md:text-5xl text-white leading-none pt-1">You're In</h1>
                        <p class="text-sm md:text-lg text-slate-200 font-semibold">{{ $game->name }}</p>
                        @if($isTeamMode && $player)
                            <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-md bg-canvas/80 border border-white/15">
                                <span class="w-2.5 h-2.5 rounded-full" style="background-color: {{ $player->color }}"></span>
                                <span class="text-xs font-bold text-white">Playing on {{ $player->name }}</span>
                            </div>
                        @endif
                        <p class="text-xs md:text-sm text-slate-400">Waiting for the Game Master to start the match...</p>
                    </div>

                    @php
                        $topCount = max(1, (int) $game->top_answers_count);
                        $maxCount = max($topCount + 1, (int) $game->max_answers_per_category);
                        $safeFlex = 2.6;
                        $frictionFlex = 1;
                    @endphp
                    <div class="fx-card p-4 md:p-6 space-y-3.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="fx-kicker">Quick Rules</span>
                            <span class="fx-tabular text-[10px] sm:text-xs font-bold uppercase tracking-wider text-safe">Rank = Points</span>
                        </div>

                        <!-- Flat Numbered Rank Strip (1..10 -> Friction Cliff) -->
                        <div class="space-y-1.5">
                            <div class="flex items-end gap-1.5 fx-tabular text-[10px] sm:text-xs font-bold leading-none">
                                <div class="flex items-center justify-between" style="flex: {{ $safeFlex }} 1 0%">
                                    <span class="text-slate-400">#1 <span class="text-safe/80">+1</span></span>
                                    <span class="text-safe">#{{ $topCount }} +{{ $topCount }}</span>
                                </div>
                                <div class="text-center text-friction" style="flex: {{ $frictionFlex }} 1 0%">
                                    #{{ $topCount + 1 }}–#{{ $maxCount }}
                                </div>
                            </div>

                            <div class="flex items-stretch gap-1.5 h-8 sm:h-9">
                                <div class="flex items-stretch gap-[2px] sm:gap-1"
                                     style="flex: {{ $safeFlex }} 1 0%"
                                     aria-label="Top {{ $topCount }} ranks earn +1 up to +{{ $topCount }} points">
                                    @for($rank = 1; $rank <= $topCount; $rank++)
                                        @php
                                            $t = $topCount > 1 ? ($rank - 1) / ($topCount - 1) : 1;
                                            $bgAlpha = round(0.06 + $t * 0.30, 2);
                                            $borderAlpha = round(0.16 + $t * 0.64, 2);
                                            $isPeak = $rank === $topCount;
                                        @endphp
                                        <span class="flex-1 min-w-0 rounded-[4px] border flex items-center justify-center fx-tabular text-[10px] sm:text-xs leading-none {{ $isPeak ? 'text-white font-extrabold' : 'text-safe font-bold' }}"
                                              style="background-color: rgba(34, 211, 155, {{ $bgAlpha }}); border-color: rgba(34, 211, 155, {{ $borderAlpha }});">
                                            {{ $rank }}
                                        </span>
                                    @endfor
                                </div>
                                <div class="rounded-[5px] border border-friction/65 bg-[#2a1219] flex items-center justify-center px-1.5"
                                     style="flex: {{ $frictionFlex }} 1 0%">
                                    <span class="fx-tabular text-xs sm:text-sm font-extrabold text-friction whitespace-nowrap">{{ $game->friction_penalty }} pts</span>
                                </div>
                            </div>

                            <div class="flex items-center gap-1.5 text-[10px] sm:text-[11px] leading-none">
                                <div class="text-slate-400 truncate" style="flex: {{ $safeFlex }} 1 0%">
                                    Aim deeper toward #{{ $topCount }} for more points
                                </div>
                                <div class="text-center text-friction/90 font-semibold uppercase tracking-wider text-[9px] sm:text-[10px]" style="flex: {{ $frictionFlex }} 1 0%">
                                    Friction
                                </div>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-2.5 pt-1">
                            <div class="fx-subcard px-3 py-2.5 text-left">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-xs font-bold text-slate-200">Not on List</span>
                                    <span class="fx-tabular text-xs sm:text-sm font-extrabold text-friction">{{ $game->not_on_list_penalty }} pts</span>
                                </div>
                                <p class="text-[10px] sm:text-[11px] text-slate-400 mt-0.5">
                                    @if($isBlindMode)
                                        Blind answers · Duplicates OK
                                    @elseif($isTeamMode)
                                        Unique answers · Majority vote
                                    @else
                                        Unique answers · No repeats
                                    @endif
                                </p>
                            </div>
                            <div class="bg-[#231d0f] border border-gold/40 rounded-lg px-3 py-2.5 text-left">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-xs font-bold text-slate-200">{{ $game->doubles_per_player }} {{ \Illuminate\Support\Str::plural('Double', $game->doubles_per_player) }}</span>
                                    <span class="fx-tabular text-xs sm:text-sm font-extrabold text-gold">{{ $game->double_multiplier }}×</span>
                                </div>
                                <p class="text-[10px] sm:text-[11px] text-slate-400 mt-0.5">Lock in during Category Intro</p>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="md:col-span-5 fx-card p-4 md:p-6 flex flex-col gap-3.5">
                    <div class="flex items-center justify-between">
                        <span class="fx-kicker">{{ $isTeamMode ? 'Teams In Lobby' : 'Players In Lobby' }}</span>
                        <span class="fx-tabular text-xs md:text-sm font-bold text-signal">{{ $activePlayers->count() }} {{ $isTeamMode ? \Illuminate\Support\Str::plural('team', $activePlayers->count()) : 'joined' }}</span>
                    </div>
                    <div class="space-y-2 flex-1">
                        @foreach($activePlayers as $p)
                            <div class="fx-subcard px-3.5 py-2.5 md:py-3 flex items-center justify-between gap-2 {{ $p->id === $player->id ? 'border-signal/50 bg-signal/[0.07]' : '' }}">
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <span class="w-2.5 h-2.5 md:w-3 md:h-3 rounded-full shrink-0" style="background-color: {{ $p->color }}"></span>
                                    <span class="text-sm md:text-base font-bold text-white truncate">{{ $p->name }}</span>
                                </div>
                                <div class="flex items-center gap-2 shrink-0">
                                    @if($isTeamMode)
                                        <span class="fx-tabular text-[11px] text-slate-400">{{ $p->active_members_count ?? 0 }}</span>
                                    @endif
                                    @if($p->id === $player->id)
                                        <span class="fx-tabular text-[10px] md:text-xs font-bold uppercase text-signal">{{ $isTeamMode ? 'Your Team' : 'You' }}</span>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>

        @elseif($gameStatus === 'playing' && $currentRound)
            @if($showRules)
                <div class="space-y-4">
                    <div class="fx-card p-5 sm:p-6 text-center">
                        <p class="fx-kicker mb-1">Match Briefing</p>
                        <h1 class="fx-display text-3xl sm:text-4xl text-white leading-none">How to Play</h1>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3.5">
                        <div class="fx-card p-4 sm:p-5 space-y-1.5">
                            <span class="fx-kicker text-safe">Top {{ $game->top_answers_count }}</span>
                            <p class="text-sm text-slate-300 leading-relaxed">
                                Name items closer to <strong class="text-white">#{{ $game->top_answers_count }}</strong> for higher points (+1 to +{{ $game->top_answers_count }}).
                                @if($isBlindMode)
                                    Everyone answers blindly at once — duplicates allowed!
                                @elseif($isTeamMode)
                                    Pitch answers privately — majority vote locks your team's pick.
                                @else
                                    No duplicate answers allowed in a round.
                                @endif
                            </p>
                        </div>

                        <div class="fx-friction-card p-4 sm:p-5 space-y-1.5">
                            <span class="fx-kicker !text-friction">Friction Zone (#{{ $game->top_answers_count + 1 }}–#{{ $game->max_answers_per_category }})</span>
                            <p class="text-sm text-slate-200 leading-relaxed">Overshooting costs <strong class="text-friction">{{ $game->friction_penalty }} points</strong>. Off-list answers cost {{ $game->not_on_list_penalty }} pts.</p>
                        </div>

                        <div class="bg-[#231d0f] border border-gold/45 rounded-lg p-4 sm:p-5 space-y-1.5">
                            <span class="fx-kicker !text-gold">{{ $game->double_multiplier }}× Double</span>
                            <p class="text-sm text-slate-300 leading-relaxed">
                                Must be locked in during the <strong class="text-white">Category Intro</strong> before answering begins. Doubles points — or penalties!
                            </p>
                        </div>
                    </div>

                    <div class="fx-subcard p-3.5 sm:p-4 border-signal/30 bg-signal/[0.06] flex items-start gap-2.5">
                        <span class="fx-badge bg-signal/15 text-signal border border-signal/35 shrink-0 mt-0.5">Smart Match</span>
                        <p class="text-xs sm:text-sm text-slate-200 leading-relaxed">
                            <strong class="text-white">Minor typos are matched automatically</strong> — and the Game Master can override any match if it's clear you meant an answer on the list.
                        </p>
                    </div>

                    <p class="text-center fx-kicker pt-2">Round 1 starting shortly...</p>
                </div>

            @elseif($roundStatus === 'intro')
                <div class="flex-1 flex flex-col items-center justify-center text-center gap-4 pt-3 pb-10 max-w-xl mx-auto w-full">
                    <span class="fx-badge bg-surface-elev text-signal border border-white/10">
                        Round {{ $currentRoundNumber }} / {{ $game->total_rounds }}
                    </span>
                    <h1 class="fx-display text-3xl sm:text-5xl text-white leading-tight">{{ $currentRound->category->title }}</h1>
                    @if($currentRound->category->attribution)
                        <span class="fx-badge bg-surface border border-white/15 text-signal">{{ $currentRound->category->attribution }}</span>
                    @endif
                    @if($currentRound->category->description)
                        <p class="text-sm text-slate-300 max-w-md leading-relaxed">{{ $currentRound->category->description }}</p>
                    @endif

                    @if($isTeamMode && $huddleState)
                        <!-- Team Mode Intro Huddle: Round Confidence + 2x Double Vote -->
                        <div class="w-full fx-card p-4 sm:p-5 space-y-4 text-left mt-2 border-signal/35">
                            <div class="flex items-center justify-between gap-2">
                                <div>
                                    <span class="fx-kicker text-signal">Private Team Intro</span>
                                    <p class="text-xs text-slate-400 mt-0.5">Signal how confident you feel about this category before answering starts</p>
                                </div>
                                <span class="fx-tabular text-[11px] font-bold text-slate-400 shrink-0">{{ $huddleState['memberCount'] }} on team</span>
                            </div>

                            <!-- Round Confidence -->
                            <div class="space-y-1.5">
                                <span class="fx-kicker">Your Round Confidence</span>
                                <div class="grid grid-cols-3 gap-2">
                                    @foreach([
                                        'low' => ['label' => 'Low', 'active' => 'border-friction bg-friction/15 text-friction'],
                                        'medium' => ['label' => 'Medium', 'active' => 'border-gold bg-gold/15 text-gold'],
                                        'high' => ['label' => 'High', 'active' => 'border-safe bg-safe/15 text-safe'],
                                    ] as $lvl => $cfg)
                                        @php
                                            $selected = ($huddleState['roundConfidence']['mine'] ?? null) === $lvl;
                                            $cnt = $huddleState['roundConfidence'][$lvl] ?? 0;
                                        @endphp
                                        <button type="button"
                                                wire:click="setRoundConfidence('{{ $lvl }}')"
                                                class="py-2.5 px-2 rounded-lg border text-center transition cursor-pointer {{ $selected ? $cfg['active'] : 'border-white/15 bg-canvas/70 text-slate-300 hover:border-white/35' }}">
                                            <span class="block text-xs font-extrabold uppercase tracking-wider">{{ $cfg['label'] }}</span>
                                            <span class="block fx-tabular text-[11px] opacity-80 mt-0.5">{{ $cnt }} {{ $cnt === 1 ? 'vote' : 'votes' }}</span>
                                        </button>
                                    @endforeach
                                </div>
                            </div>

                            <!-- Team 2x Double Vote -->
                            @if($huddleState['doubleVotes']['canUse'])
                                @php
                                    $dv = $huddleState['doubleVotes'];
                                @endphp
                                <div class="pt-3 border-t border-white/10 space-y-2.5">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="fx-kicker !text-gold">{{ $game->double_multiplier }}× Double Vote</span>
                                        <div class="flex items-center gap-1.5">
                                            <span class="fx-tabular text-xs font-bold {{ $dv['active'] ? 'text-safe' : 'text-gold' }}">
                                                {{ $dv['count'] }}/{{ $dv['needed'] }} needed
                                            </span>
                                            @if($dv['active'])
                                                <span class="fx-badge bg-safe text-canvas">Active</span>
                                            @endif
                                        </div>
                                    </div>
                                    <div class="grid grid-cols-2 gap-2 bg-canvas p-1.5 rounded-lg border border-white/15">
                                        <button type="button"
                                                wire:click="setTeamDoubleVote(false)"
                                                class="py-2.5 px-3 rounded-md text-xs sm:text-sm font-extrabold uppercase tracking-wider transition cursor-pointer {{ !$dv['mine'] ? 'bg-surface-elev text-white border border-white/25' : 'text-slate-400 hover:text-white' }}">
                                            Save {{ $game->double_multiplier }}×
                                        </button>
                                        <button type="button"
                                                wire:click="setTeamDoubleVote(true)"
                                                class="py-2.5 px-3 rounded-md text-xs sm:text-sm font-extrabold uppercase tracking-wider transition cursor-pointer {{ $dv['mine'] ? 'bg-gold text-canvas' : 'text-gold/80 hover:text-gold hover:bg-gold/10' }}">
                                            {{ $dv['mine'] ? '✓ Voted ' . $game->double_multiplier . '×' : 'Vote ' . $game->double_multiplier . '×' }}
                                        </button>
                                    </div>
                                    <p class="text-[11px] text-slate-400 text-center">Locks once answering begins · Doubles points or penalties</p>
                                </div>
                            @else
                                <div class="pt-2 border-t border-white/10 text-center">
                                    <span class="text-xs text-slate-500">Your team has used all {{ $game->double_multiplier }}× doubles.</span>
                                </div>
                            @endif
                        </div>
                    @else
                        <!-- Classic / Blind Solo: Explicit 2-Choice Multiplier Selector during Intro -->
                        @if($player->canUseDouble())
                            @php $remainingDoubles = $player->doublesRemaining(); @endphp
                            <div class="w-full max-w-md mt-2 fx-card p-4 sm:p-5 space-y-3 text-left border-gold/35">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="fx-kicker !text-gold">Round Multiplier</span>
                                    <span class="fx-badge bg-gold/15 text-gold border border-gold/40">
                                        {{ $remainingDoubles }} {{ \Illuminate\Support\Str::plural('Double', $remainingDoubles) }} Left
                                    </span>
                                </div>
                                <div class="grid grid-cols-2 gap-2 bg-canvas p-1.5 rounded-lg border border-white/15">
                                    <button type="button"
                                            wire:click="setIntroDouble(false)"
                                            class="py-3 px-3 rounded-md text-xs sm:text-sm font-extrabold uppercase tracking-wider transition cursor-pointer {{ !$hasIntroDouble ? 'bg-surface-elev text-white border border-white/25' : 'text-slate-400 hover:text-white' }}">
                                        Normal (1×)
                                    </button>
                                    <button type="button"
                                            wire:click="setIntroDouble(true)"
                                            class="py-3 px-3 rounded-md text-xs sm:text-sm font-extrabold uppercase tracking-wider transition cursor-pointer {{ $hasIntroDouble ? 'bg-gold text-canvas' : 'text-gold/85 hover:text-gold hover:bg-gold/10' }}">
                                        {{ $hasIntroDouble ? '✓ ' . $game->double_multiplier . '× Active' : 'Use ' . $game->double_multiplier . '× Double' }}
                                    </button>
                                </div>
                                <p class="text-xs text-slate-400 text-center">
                                    @if($hasIntroDouble)
                                        <span class="text-gold font-semibold">{{ $game->double_multiplier }}× Double will lock in</span> when answering begins — doubles points or penalty.
                                    @else
                                        Choose before answering starts — doubles points or penalty.
                                    @endif
                                </p>
                            </div>
                        @else
                            <span class="fx-badge bg-surface border border-white/10 text-slate-400 mt-2">No {{ $game->double_multiplier }}× Doubles Remaining</span>
                        @endif
                    @endif

                    <p class="fx-kicker text-signal mt-2">Waiting for GM to open answering...</p>
                </div>

            @elseif($roundStatus === 'collecting')
                <div class="space-y-4">
                    <!-- Category Header Card -->
                    <div class="fx-card p-4 sm:p-5 text-center space-y-1.5">
                        <div class="flex items-center justify-center gap-2 flex-wrap">
                            <span class="fx-kicker">Round {{ $currentRoundNumber }} of {{ $game->total_rounds }}</span>
                            @if($hasIntroDouble || $myAnswerWasDoubled)
                                <span class="fx-badge bg-gold text-canvas">{{ $game->double_multiplier }}× Double Active</span>
                            @endif
                        </div>
                        <h1 class="fx-display text-3xl sm:text-4xl text-white leading-tight">{{ $currentRound->category->title }}</h1>
                        @if($currentRound->category->attribution || $currentRound->category->description)
                            <div class="flex flex-wrap items-center justify-center gap-x-2.5 gap-y-1 pt-0.5">
                                @if($currentRound->category->attribution)
                                    <span class="fx-badge bg-surface-elev border border-white/15 text-signal">{{ $currentRound->category->attribution }}</span>
                                @endif
                                @if($currentRound->category->description)
                                    <span class="text-xs sm:text-sm text-slate-300">{{ $currentRound->category->description }}</span>
                                @endif
                            </div>
                        @endif
                    </div>

                    <!-- Prominent Turn & Timer Banner -->
                    @if(!$allAnswered)
                        @if($isBlindMode)
                            <div class="bg-signal/12 border-2 border-signal rounded-lg p-3.5 sm:px-5 flex items-center justify-between gap-3">
                                <div class="text-left min-w-0">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <span class="fx-badge bg-signal text-canvas">● Blind Round</span>
                                        <span class="fx-badge bg-gold/15 text-gold border border-gold/35">Duplicates OK</span>
                                    </div>
                                    <p class="text-xs sm:text-sm text-slate-200 mt-1">
                                        Everyone answers at once — answers stay hidden until reveal
                                    </p>
                                </div>
                                @if($timerMode === 'countdown' && $timerRunning)
                                    <div class="fx-tabular text-4xl font-extrabold leading-none shrink-0" :class="timerSeconds <= 5 ? 'text-friction' : 'text-gold'">
                                        <span x-text="timerSeconds"></span><span class="text-xl opacity-60">s</span>
                                    </div>
                                @else
                                    <span class="fx-badge bg-surface-elev text-slate-300 border border-white/15 shrink-0">No Timer</span>
                                @endif
                            </div>
                        @elseif($isMyTurn)
                            <div class="bg-signal/12 border-2 border-signal rounded-lg p-3.5 sm:px-5 flex items-center justify-between gap-3">
                                <div class="text-left min-w-0">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <span class="fx-badge bg-signal text-canvas">● {{ $isTeamMode ? "It's Your Team's Turn" : "It's Your Turn" }}</span>
                                        @if($currentTurnIndex === 0)
                                            <span class="fx-badge bg-gold/20 text-gold border border-gold/40">First Up</span>
                                        @endif
                                    </div>
                                    <p class="text-xs sm:text-sm text-slate-200 mt-1">
                                        @if($isTeamMode)
                                            Majority vote locks your team's answer automatically
                                        @else
                                            Aim close to #{{ $game->top_answers_count }} — avoid Friction
                                        @endif
                                    </p>
                                </div>
                                @if($timerMode === 'countdown' && $timerRunning)
                                    <div class="fx-tabular text-4xl font-extrabold leading-none shrink-0" :class="timerSeconds <= 5 ? 'text-friction' : 'text-gold'">
                                        <span x-text="timerSeconds"></span><span class="text-xl opacity-60">s</span>
                                    </div>
                                @else
                                    <span class="fx-badge bg-surface-elev text-slate-300 border border-white/15 shrink-0">No Timer</span>
                                @endif
                            </div>
                        @else
                            <div class="fx-card border-white/15 p-3.5 sm:px-5 flex items-center justify-between gap-3">
                                <div class="flex items-center gap-3 min-w-0">
                                    @if($currentTurnPlayerColor)
                                        <span class="w-3.5 h-3.5 rounded-full shrink-0" style="background-color: {{ $currentTurnPlayerColor }}"></span>
                                    @endif
                                    <div class="text-left min-w-0">
                                        <span class="fx-kicker block">Currently Answering</span>
                                        <p class="text-sm sm:text-base font-extrabold text-white truncate mt-0.5">
                                            {{ $currentTurnPlayerName ?? 'Waiting...' }}
                                            @if($myTurnPosition)
                                                <span class="text-xs font-medium text-slate-400">· {{ $isTeamMode ? 'Your team is' : 'You are' }} #{{ $myTurnPosition }}</span>
                                            @endif
                                        </p>
                                    </div>
                                </div>
                                @if($timerMode === 'countdown' && $timerRunning)
                                    <div class="fx-tabular text-3xl sm:text-4xl font-extrabold leading-none shrink-0" :class="timerSeconds <= 5 ? 'text-friction' : 'text-gold'">
                                        <span x-text="timerSeconds"></span><span class="text-lg opacity-60">s</span>
                                    </div>
                                @else
                                    <span class="fx-badge bg-surface-elev text-slate-400 border border-white/10 shrink-0">Untimed</span>
                                @endif
                            </div>
                        @endif
                    @endif

                    <!-- Responsive 2-column body -->
                    <div class="grid grid-cols-1 md:grid-cols-12 gap-4 md:gap-5 items-stretch">
                        <!-- Answer Input / Team Huddle / Submitted State -->
                        <div class="md:col-span-7 flex flex-col">
                            @if($hasSubmitted)
                                @php $didTimeOut = $submittedAnswer === null || trim((string) $submittedAnswer) === '' || $submittedAnswer === 'Timed Out'; @endphp
                                <div class="flex-1 rounded-lg p-6 text-center flex flex-col items-center justify-center space-y-2.5 border {{ $didTimeOut ? 'bg-[#2a1219] border-friction/55' : 'bg-safe/10 border-safe/40' }}">
                                    <div class="flex items-center justify-center gap-2">
                                        @if($didTimeOut)
                                            <span class="fx-badge bg-friction text-white">No Answer</span>
                                        @else
                                            <span class="fx-badge bg-safe text-canvas">✓ {{ $isTeamMode ? 'Team Locked In' : 'Locked In' }}</span>
                                        @endif
                                        @if($myAnswerWasDoubled)
                                            <span class="fx-badge bg-gold text-canvas">{{ $game->double_multiplier }}× Double</span>
                                        @endif
                                    </div>
                                    <p class="text-2xl sm:text-3xl font-extrabold text-white break-words">
                                        {{ $didTimeOut ? 'No Answer Provided' : '"' . $submittedAnswer . '"' }}
                                    </p>
                                    <p class="text-xs sm:text-sm text-slate-400">
                                        @if($didTimeOut)
                                            Time expired ({{ $game->not_on_list_penalty }} pts) — waiting for remaining {{ $isTeamMode ? 'teams' : 'players' }}...
                                        @elseif(count($submittedPlayerIds) >= count($turnOrder))
                                            All answers in — waiting for reveal...
                                        @else
                                            {{ count($submittedPlayerIds) }} of {{ count($turnOrder) }} {{ $isTeamMode ? 'teams' : 'players' }} locked in
                                        @endif
                                    </p>
                                </div>

                            @elseif($isTeamMode && $huddleState)
                                <!-- Two-Phase Private Team Huddle (Phase 1: Pitch Ideas -> Phase 2: Ranked-Choice Vote) -->
                                @php
                                    $runoffMode = $huddleState['runoffMode'] ?? null;
                                    $huddlePhase = $huddleState['phase'] ?? 'pitching';
                                    $pitchSecsLeft = (int) ($huddleState['pitchSecondsLeft'] ?? 0);
                                    $readyInfo = $huddleState['readyToVote'] ?? ['count' => 0, 'needed' => 1, 'mine' => false];
                                    $hasAvailableSuggestions = collect($huddleState['suggestions'])->contains(fn ($s) => !$s['is_taken']);
                                @endphp
                                <div class="flex-1 fx-card p-4 sm:p-5 flex flex-col gap-3.5 {{ $runoffMode ? 'border-gold/75' : ($huddlePhase === 'voting' ? 'border-safe/65' : ($isMyTurn ? 'border-signal/60' : '')) }}">
                                    <!-- Phase Stepper Header -->
                                    <div class="flex items-center justify-between gap-2 flex-wrap">
                                        <div class="flex items-center gap-2">
                                            <span class="fx-badge {{ $huddlePhase === 'pitching' ? 'bg-signal text-canvas' : 'bg-surface-elev text-slate-400 border border-white/10' }}">
                                                1 · Pitch
                                            </span>
                                            <span class="text-slate-600 text-xs">&rarr;</span>
                                            <span class="fx-badge {{ $huddlePhase === 'voting' ? ($runoffMode ? 'bg-gold text-canvas' : 'bg-safe text-canvas') : 'bg-surface-elev text-slate-400 border border-white/10' }}">
                                                2 · {{ $runoffMode === 'tie' ? 'Tiebreaker' : 'Rank & Vote' }}
                                            </span>
                                        </div>
                                        <span class="fx-badge bg-surface-elev text-slate-300 border border-white/10 shrink-0">
                                            @if($huddlePhase === 'voting')
                                                {{ $huddleState['votersCastCount'] ?? 0 }}/{{ $huddleState['memberCount'] }} Voted
                                            @else
                                                Need {{ $huddleState['majorityNeeded'] }}/{{ $huddleState['memberCount'] }}
                                            @endif
                                        </span>
                                    </div>

                                    <div>
                                        <p class="text-xs text-slate-300 leading-relaxed">
                                            @if($runoffMode === 'tie')
                                                <strong class="text-gold">⚡ Tiebreaker!</strong> Tap answers in order (<strong class="text-gold">#1</strong>, <strong class="text-signal">#2</strong>...) to break the tie.
                                            @elseif($runoffMode === 'no_votes')
                                                <strong class="text-gold">⚡ Vote Required!</strong> Tap your top choices (<strong class="text-gold">#1</strong>, <strong class="text-signal">#2</strong>...) before the 15s clock expires!
                                            @elseif($huddlePhase === 'voting')
                                                Tap answers in order of preference (<strong class="text-gold">#1</strong>, <strong class="text-signal">#2</strong>, #3...). Majority <strong class="text-white">#1</strong> locks immediately; otherwise ranked-choice decides!
                                            @elseif($isMyTurn)
                                                Pitch ideas for your team! Voting opens automatically{{ $pitchSecsLeft > 0 ? " in ~{$pitchSecsLeft}s" : '' }} or once {{ $readyInfo['needed'] }}/{{ $huddleState['memberCount'] }} tap Ready.
                                            @else
                                                Pre-pitch ideas while waiting — ranked-choice voting unlocks on your team's turn.
                                            @endif
                                        </p>
                                    </div>

                                    <!-- Phase 1: Pitch Form + Answer Confidence -->
                                    @if($huddlePhase === 'pitching')
                                        <div class="space-y-2.5 pb-3.5 border-b border-white/10">
                                            <div class="flex gap-2">
                                                <input type="text"
                                                       wire:model="pitchText"
                                                       wire:keydown.enter="pitchAnswer"
                                                       placeholder="Pitch an answer to your team..."
                                                       autocomplete="off"
                                                       autocorrect="off"
                                                       class="fx-input flex-1 text-base font-bold">
                                                <button type="button"
                                                        wire:click="pitchAnswer"
                                                        wire:loading.attr="disabled"
                                                        wire:target="pitchAnswer"
                                                        class="fx-btn fx-btn-primary !px-4 shrink-0">
                                                    Pitch
                                                </button>
                                            </div>

                                            <div class="flex items-center justify-between gap-2 flex-wrap">
                                                <span class="fx-kicker !text-[10px]">Confidence</span>
                                                <div class="grid grid-cols-3 gap-1.5">
                                                    @foreach([
                                                        'guess' => 'Guess',
                                                        'confident' => 'Confident',
                                                        'certain' => 'Certain',
                                                    ] as $confKey => $confLabel)
                                                        <button type="button"
                                                                wire:click="$set('pitchConfidence', '{{ $confKey }}')"
                                                                class="px-2.5 py-1 rounded text-[11px] font-bold uppercase tracking-wider border transition cursor-pointer {{ $pitchConfidence === $confKey ? 'bg-signal text-canvas border-signal' : 'bg-canvas text-slate-300 border-white/15 hover:border-white/35' }}">
                                                            {{ $confLabel }}
                                                        </button>
                                                    @endforeach
                                                </div>
                                            </div>

                                            @if($isMyTurn && $hasAvailableSuggestions)
                                                <button type="button"
                                                        wire:click="toggleReadyToVote"
                                                        class="w-full py-2 px-3 rounded-lg text-xs font-extrabold uppercase tracking-wider border transition cursor-pointer flex items-center justify-between {{ $readyInfo['mine'] ? 'bg-safe/15 border-safe text-safe' : 'bg-surface-elev border-white/20 text-white hover:border-safe/60' }}">
                                                    <span>{{ $readyInfo['mine'] ? '✓ Ready to Vote (tap to undo)' : 'Done Pitching — Start Voting →' }}</span>
                                                    <span class="fx-tabular">{{ $readyInfo['count'] }}/{{ $readyInfo['needed'] }}</span>
                                                </button>
                                            @endif

                                            @if($huddleError)
                                                <p class="text-xs font-semibold text-friction">{{ $huddleError }}</p>
                                            @endif
                                        </div>
                                    @else
                                        <!-- Phase 2: Ballot Controls -->
                                        <div class="flex items-center justify-between gap-2 pb-2 border-b border-white/10">
                                            <span class="fx-kicker {{ $runoffMode ? '!text-gold' : 'text-safe' }}">
                                                Ranked-Choice Ballot · Tap #1, #2, #3...
                                            </span>
                                            @if(($huddleState['myRankedCount'] ?? 0) > 0)
                                                <button type="button"
                                                        wire:click="clearMyBallot"
                                                        class="text-[11px] font-bold uppercase tracking-wider text-slate-400 hover:text-white cursor-pointer">
                                                    Clear Ranks
                                                </button>
                                            @endif
                                        </div>
                                        @if($huddleError)
                                            <p class="text-xs font-semibold text-friction">{{ $huddleError }}</p>
                                        @endif
                                    @endif

                                    <!-- Suggestions Board (Pitch List in Phase 1 / Interactive Ranked-Choice Ballot in Phase 2) -->
                                    <div class="space-y-2 flex-1">
                                        @if(empty($huddleState['suggestions']))
                                            <div class="py-6 px-4 rounded-lg border border-dashed border-white/15 bg-canvas/40 text-center">
                                                <p class="text-sm font-semibold text-slate-300">No pitches yet</p>
                                                <p class="text-xs text-slate-400 mt-1">Pitch ideas above — once everyone's ready, you'll rank &amp; vote for the winner.</p>
                                            </div>
                                        @else
                                            @foreach($huddleState['suggestions'] as $s)
                                                @php
                                                    $confClass = match($s['confidence']) {
                                                        'certain' => 'bg-safe/15 text-safe border-safe/35',
                                                        'confident' => 'bg-signal/15 text-signal border-signal/35',
                                                        default => 'bg-surface-elev text-slate-300 border-white/15',
                                                    };
                                                    $myRank = $s['my_rank'] ?? null;
                                                    $canVoteNow = ($huddlePhase === 'voting' || $huddleState['memberCount'] <= 1) && !$s['is_taken'];
                                                @endphp
                                                <div wire:key="suggestion-{{ $s['id'] }}" class="space-y-1.5">
                                                    @if($canVoteNow)
                                                        <button type="button"
                                                                wire:click="voteForSuggestion('{{ $s['id'] }}')"
                                                                class="w-full text-left rounded-lg px-3.5 py-3 border transition flex items-center justify-between gap-3 cursor-pointer {{ $myRank === 1 ? 'bg-gold/15 border-gold' : ($myRank !== null ? 'bg-signal/12 border-signal/70' : 'bg-canvas/75 border-white/15 hover:border-white/45') }}">
                                                            <div class="flex items-center gap-3 min-w-0">
                                                                @if($myRank !== null)
                                                                    <span class="w-7 h-7 rounded-md fx-tabular text-xs font-extrabold flex items-center justify-center shrink-0 {{ $myRank === 1 ? 'bg-gold text-canvas' : ($myRank === 2 ? 'bg-signal text-canvas' : 'bg-surface-elev text-white border border-white/20') }}">
                                                                        #{{ $myRank }}
                                                                    </span>
                                                                @else
                                                                    <span class="w-7 h-7 rounded-md fx-tabular text-xs font-bold flex items-center justify-center shrink-0 border border-dashed border-white/25 text-slate-500">
                                                                        +
                                                                    </span>
                                                                @endif
                                                                <div class="min-w-0 space-y-0.5">
                                                                    <div class="flex items-center gap-2 flex-wrap">
                                                                        <span class="text-base font-extrabold text-white break-words">{{ $s['text'] }}</span>
                                                                        <span class="fx-badge text-[10px] border {{ $confClass }}">{{ ucfirst($s['confidence']) }}</span>
                                                                        @if($s['is_irv_leader'])
                                                                            <span class="fx-badge bg-safe/15 text-safe border border-safe/40 text-[10px]">Leading</span>
                                                                        @endif
                                                                    </div>
                                                                    <span class="block text-[11px] {{ $myRank === 1 ? 'text-gold font-semibold' : ($myRank !== null ? 'text-signal font-semibold' : 'text-slate-400') }}">
                                                                        @if($myRank === 1)
                                                                            ★ Your #1 choice (tap to unrank)
                                                                        @elseif($myRank !== null)
                                                                            Your #{{ $myRank }} backup choice (tap to unrank)
                                                                        @else
                                                                            Tap to rank as #{{ ($huddleState['myRankedCount'] ?? 0) + 1 }}
                                                                        @endif
                                                                    </span>
                                                                </div>
                                                            </div>
                                                            <div class="shrink-0 text-right">
                                                                <span class="fx-tabular text-sm font-extrabold {{ $s['has_majority'] ? 'text-safe' : 'text-white' }}">
                                                                    {{ $s['votes'] }}/{{ $huddleState['majorityNeeded'] }}
                                                                </span>
                                                                <span class="block text-[10px] uppercase tracking-wider text-slate-400">#1 votes</span>
                                                            </div>
                                                        </button>
                                                    @else
                                                        <div class="w-full text-left rounded-lg px-3.5 py-2.5 border flex items-center justify-between gap-3 {{ $s['is_taken'] ? 'bg-[#2a1219]/60 border-friction/40 opacity-60' : 'bg-canvas/60 border-white/12' }}">
                                                            <div class="flex items-center gap-2 flex-wrap min-w-0">
                                                                <span class="text-base font-extrabold {{ $s['is_taken'] ? 'text-slate-400 line-through' : 'text-white' }} break-words">{{ $s['text'] }}</span>
                                                                <span class="fx-badge text-[10px] border {{ $confClass }}">{{ ucfirst($s['confidence']) }}</span>
                                                                @if($s['is_taken'])
                                                                    <span class="fx-badge bg-friction text-white text-[10px]">Taken</span>
                                                                @endif
                                                            </div>
                                                            <span class="fx-tabular text-[10px] font-bold uppercase text-slate-500 shrink-0">
                                                                {{ $s['is_taken'] ? 'Unavailable' : 'Pitched' }}
                                                            </span>
                                                        </div>
                                                    @endif
                                                </div>
                                            @endforeach
                                        @endif
                                    </div>
                                </div>

                            @else
                                <!-- Classic / Blind Solo Answer Input -->
                                <div class="flex-1 fx-card p-4 sm:p-5 flex flex-col justify-between gap-4 {{ $isMyTurn ? 'border-signal/60' : '' }}">
                                    <div class="space-y-3.5">
                                        <div>
                                            <div class="flex items-center justify-between gap-2 mb-1.5">
                                                <label class="block fx-kicker">Your Answer</label>
                                                @if($isBlindMode)
                                                    <span class="fx-tabular text-[10px] font-bold uppercase tracking-wider text-signal">● Blind Submit</span>
                                                @elseif($isMyTurn)
                                                    <span class="fx-tabular text-[10px] font-bold uppercase tracking-wider text-signal">● Your Turn</span>
                                                @else
                                                    <span class="fx-tabular text-[10px] font-bold uppercase tracking-wider text-slate-400">Drafting · Wait for turn</span>
                                                @endif
                                            </div>
                                            <input type="text"
                                                   wire:model="answerText"
                                                   @if($isMyTurn) wire:keydown.enter="submitAnswer" @endif
                                                   placeholder="{{ $isMyTurn ? 'Type your answer...' : 'Draft your answer while waiting...' }}"
                                                   autocomplete="off"
                                                   autocorrect="off"
                                                   class="fx-input text-center text-xl font-bold !py-3.5 {{ $isMyTurn ? 'border-signal/55 focus:border-signal' : 'border-white/20 focus:border-white/40' }}">
                                            @if($submitError)
                                                <p class="text-xs font-semibold text-friction text-center mt-1.5">{{ $submitError }}</p>
                                            @endif
                                        </div>

                                        @if($hasIntroDouble)
                                            <div class="flex items-center justify-between gap-3 bg-gold/15 border border-gold/45 rounded-lg px-3.5 py-2.5">
                                                <div>
                                                    <div class="text-sm font-bold text-gold">{{ $game->double_multiplier }}× Double Locked In</div>
                                                    <div class="text-[11px] text-slate-300">Armed during Category Intro</div>
                                                </div>
                                                <span class="fx-tabular text-base font-extrabold text-gold">{{ $game->double_multiplier }}×</span>
                                            </div>
                                        @endif
                                    </div>

                                    @if($isMyTurn)
                                        <button type="button"
                                                wire:click="submitAnswer"
                                                wire:loading.attr="disabled"
                                                wire:target="submitAnswer"
                                                class="fx-btn fx-btn-primary w-full !py-3.5 !text-sm">
                                            <span wire:loading.remove wire:target="submitAnswer">Lock In Answer &rarr;</span>
                                            <span wire:loading wire:target="submitAnswer">Locking In...</span>
                                        </button>
                                    @else
                                        <button type="button"
                                                disabled
                                                class="fx-btn fx-btn-ghost w-full !py-3.5 !text-sm opacity-65 cursor-not-allowed">
                                            Waiting for {{ $currentTurnPlayerName ?? 'your turn' }}...
                                        </button>
                                    @endif
                                </div>
                            @endif
                        </div>

                        <!-- Live Answer Order / Lock-In Progress (Team Names ONLY in Team Mode!) -->
                        <div class="md:col-span-5 fx-card p-4 sm:p-5 flex flex-col gap-2.5">
                            <div class="flex items-center justify-between">
                                <span class="fx-kicker">{{ $isBlindMode ? 'Answer Status' : ($isTeamMode ? 'Team Order' : 'Turn Order') }}</span>
                                <span class="fx-tabular text-xs font-bold text-slate-400">{{ count($submittedPlayerIds) }}/{{ count($turnOrder) }} In</span>
                            </div>
                            <div class="space-y-1.5 flex-1">
                                @foreach($turnOrder as $index => $p)
                                    @php
                                        $isCurrent = !$isBlindMode && $p->id === $currentTurnPlayerId;
                                        $isLocked = in_array($p->id, $submittedPlayerIds, true);
                                        $isTimedOut = in_array($p->id, $timedOutPlayerIds, true);
                                    @endphp
                                    <div class="fx-subcard px-3 py-2 flex items-center justify-between gap-2 {{ $isCurrent ? 'border-signal/70 bg-signal/[0.10]' : '' }}">
                                        <div class="flex items-center gap-2.5 min-w-0">
                                            @if(!$isBlindMode)
                                                <span class="fx-tabular text-[11px] font-bold text-slate-500 w-4 shrink-0">{{ $index + 1 }}.</span>
                                            @endif
                                            <span class="w-2.5 h-2.5 rounded-full shrink-0" style="background-color: {{ $p->color }}"></span>
                                            <span class="text-sm font-semibold text-white truncate">
                                                {{ $p->name }}@if($p->id === $player->id) <span class="text-xs text-slate-400 font-normal">({{ $isTeamMode ? 'Your Team' : 'You' }})</span>@endif
                                            </span>
                                        </div>
                                        @if($isTimedOut)
                                            <span class="fx-tabular text-[10px] font-bold uppercase text-friction shrink-0">No Answer</span>
                                        @elseif($isLocked)
                                            <span class="fx-tabular text-[10px] font-bold uppercase text-safe shrink-0">✓ Locked</span>
                                        @elseif($isBlindMode)
                                            <span class="fx-tabular text-[10px] font-bold uppercase text-signal shrink-0">Answering</span>
                                        @elseif($isCurrent)
                                            <span class="fx-tabular text-[10px] font-bold uppercase text-signal shrink-0">● Up Now</span>
                                        @else
                                            <span class="fx-tabular text-[10px] font-bold uppercase text-slate-500 shrink-0">Waiting</span>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>

            @elseif(in_array($roundStatus, ['revealing', 'friction']))
                <div class="flex-1 flex flex-col items-center justify-center text-center gap-5 pt-4 pb-16">
                    <div class="space-y-1.5">
                        <span class="fx-kicker">Round {{ $currentRoundNumber }} · Reveal</span>
                        <h1 class="fx-display text-3xl text-white leading-tight">{{ $currentRound->category->title }}</h1>
                        @if($currentRound->category->attribution)
                            <div>
                                <span class="fx-badge bg-surface border border-white/15 text-signal">{{ $currentRound->category->attribution }}</span>
                            </div>
                        @endif
                        @if($currentRound->category->description)
                            <p class="text-xs sm:text-sm text-slate-300 max-w-md mx-auto">{{ $currentRound->category->description }}</p>
                        @endif
                    </div>

                    <div class="fx-card p-6 w-full max-w-md space-y-2">
                        <p class="fx-kicker">{{ $isTeamMode ? "Your Team's Answer" : 'Your Answer' }}</p>
                        @if($submittedAnswer !== null && trim((string) $submittedAnswer) !== '' && $submittedAnswer !== 'Timed Out')
                            <div class="text-2xl font-extrabold text-white break-words">"{{ $submittedAnswer }}"</div>
                        @else
                            <p class="text-base italic text-slate-400">No Answer Provided</p>
                        @endif
                    </div>

                    <p class="fx-kicker text-signal">Watch the presentation screen</p>
                </div>

            @elseif($roundStatus === 'scoring')
                <div class="flex-1 flex flex-col items-center justify-center text-center gap-5 pt-4 pb-16">
                    <span class="fx-badge bg-safe/10 text-safe border border-safe/35">Round Complete</span>

                    <div class="fx-card p-6 w-full max-w-xs flex flex-col items-center gap-3">
                        <span class="px-3 py-1 rounded text-sm font-extrabold uppercase tracking-wide"
                              style="background-color: {{ $player->color }}; color: {{ getContrastColor($player->color) }}">
                            {{ $player->name }}
                        </span>
                        <div class="fx-tabular text-6xl font-extrabold text-white leading-none">{{ $player->total_score }}</div>
                        <span class="fx-kicker">{{ $isTeamMode ? 'Team Score' : 'Current Score' }}</span>
                    </div>

                    <p class="fx-kicker">Next round starting soon...</p>
                </div>
            @endif

        @elseif($gameStatus === 'completed')
            <div class="flex-1 flex flex-col items-center justify-center gap-5 py-6">
                <div class="text-center">
                    <p class="fx-kicker text-gold">Match Complete</p>
                    <h2 class="fx-display text-4xl text-white">Final Standings</h2>
                </div>

                <div class="fx-card p-6 w-full max-w-xs text-center flex flex-col items-center gap-2 border-gold/40">
                    <span class="px-3 py-1 rounded text-sm font-extrabold uppercase tracking-wide"
                          style="background-color: {{ $player->color }}; color: {{ getContrastColor($player->color) }}">
                        {{ $player->name }}
                    </span>
                    <div class="fx-tabular text-6xl font-extrabold text-white leading-none mt-1">{{ $player->total_score }}</div>
                    <span class="fx-kicker">{{ $isTeamMode ? 'Final Team Score' : 'Your Final Score' }}</span>
                </div>

                <div class="fx-card p-4 w-full max-w-md space-y-2">
                    <p class="fx-kicker mb-1">Leaderboard</p>
                    @foreach($game->players->filter(fn ($p) => $p->isActive())->sortByDesc('total_score')->values() as $index => $p)
                        <div class="fx-subcard px-3.5 py-2.5 flex items-center justify-between {{ $p->id === $player->id ? 'border-signal/60 bg-signal/[0.06]' : '' }}">
                            <div class="flex items-center gap-2.5">
                                <span class="fx-tabular text-xs font-bold text-slate-500 w-5">#{{ $index + 1 }}</span>
                                <span class="w-2.5 h-2.5 rounded-full" style="background-color: {{ $p->color }}"></span>
                                <span class="text-sm font-bold text-white">{{ $p->name }}</span>
                            </div>
                            <span class="fx-tabular text-lg font-extrabold text-white">{{ $p->total_score }}</span>
                        </div>
                    @endforeach
                </div>

                <a href="{{ route('player.join') }}" class="fx-btn fx-btn-primary w-full max-w-md !py-3">
                    Join Another Game
                </a>
            </div>
        @endif
    </main>
</div>
