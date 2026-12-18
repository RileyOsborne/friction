<?php

use App\Models\Game;
use App\Models\Player;
use App\Models\PlayerAnswer;
use App\Services\PlayerConnectionService;
use App\Services\GameStateMachine;
use App\Events\PlayerAnswerSubmitted;
use Livewire\Volt\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;

new #[Layout('components.layouts.player')] class extends Component {
    public Game $game;
    public ?Player $player = null;
    public ?string $sessionToken = null;

    public string $answerText = '';
    public bool $useDouble = false;
    public bool $hasSubmitted = false;
    public ?string $submittedAnswer = null;
    public ?string $submitError = null;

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
        $this->sessionToken = session('player_token');
        $playerId = session('player_id');

        if ($playerId) {
            $this->player = Player::find($playerId);
        }

        // Verify session is valid for this game
        if (!$this->player || $this->player->game_id !== $game->id) {
            session()->forget(['player_token', 'player_id']);
            $this->redirect(route('player.join'));
            return;
        }

        // Send initial heartbeat (only if not removed)
        if (!$this->player->isRemoved()) {
            app(PlayerConnectionService::class)->heartbeat($this->sessionToken);
        }

        $this->loadCurrentState();

        if ($currentRound = $this->game->currentRoundModel()) {
            $this->activeRoundId = $currentRound->id;
        }

        // Check if the game was ever active (has rounds with answers or current_round > 0)
        $hasPlayedBefore = $this->game->current_round > 0 ||
            $this->game->rounds()->whereHas('playerAnswers')->exists();
        $this->wasInActiveGame = $hasPlayedBefore;
    }

    #[On('echo:game.{game.id},.game.deleted')]
    public function handleGameDeleted(array $data): void
    {
        $this->gameDeleted = true;
    }

    #[On('echo:game.{game.id},.state.updated')]
    public function handleStateUpdate(array $data): void
    {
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
        $this->submitError = null;

        // Track if we've ever been in an active game
        if ($this->gameStatus === 'playing') {
            $this->wasInActiveGame = true;
        }

        // Refresh game and player data to get latest scores and round info
        $this->game->refresh();
        $this->player->refresh();

        // Check if we need to reset submission state for new round
        $this->checkSubmissionState();
    }

    public function loadCurrentState(): void
    {
        $this->game->refresh();
        $this->player->refresh();

        $stateMachine = $this->getStateMachine();
        $currentRound = $this->game->currentRoundModel();

        // Auto-advance if the active player's countdown has expired
        if ($currentRound && $currentRound->status === 'collecting' && $this->game->timer_running) {
            if ($stateMachine->checkAndHandleTimeout()) {
                $this->game->refresh();
                $this->player->refresh();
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

        // Track if we've ever been in an active game
        if ($this->gameStatus === 'playing') {
            $this->wasInActiveGame = true;
        }

        if ($currentRound) {
            $this->roundStatus = $currentRound->status;
        }

        // Sync live turn tracking from the state machine so polls & reloads stay authoritative
        $turnInfo = $stateMachine->getCurrentTurnInfo();
        $this->currentTurnPlayerId = $turnInfo['currentPlayer']?->id;
        $this->currentTurnPlayerName = $turnInfo['currentPlayer']?->name;
        $this->currentTurnPlayerColor = $turnInfo['currentPlayer']?->color;
        $this->currentTurnIndex = $turnInfo['currentTurnIndex'];
        $this->timerMode = $turnInfo['timerMode'];
        $this->turnDuration = (int) ($turnInfo['turnDuration'] ?? 0);
        $this->allAnswered = $turnInfo['allAnswered'];

        // Only check submission state if player is active
        if (!$this->player->isRemoved()) {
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

        if ($currentRound) {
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
                
                // Only clear the input if we just moved to a new round
                if ($this->activeRoundId !== $currentRound->id) {
                    $this->answerText = '';
                    $this->activeRoundId = $currentRound->id;
                }
            }
        } else {
            $this->hasSubmitted = false;
            $this->submittedAnswer = null;
            $this->activeRoundId = null;
        }
    }

    public function submitAnswer(): void
    {
        $this->submitError = null;

        if ($this->hasSubmitted) {
            return;
        }

        $answerToSubmit = trim($this->answerText);
        if ($answerToSubmit === '') {
            $this->submitError = 'Type an answer before locking in.';
            return;
        }

        try {
            // Enforce strict turn order on the server before accepting submission
            $stateMachine = $this->getStateMachine();
            $currentRound = $stateMachine->getCurrentRound();
            if (!$currentRound || $currentRound->status !== 'collecting') {
                return;
            }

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

            $shouldDouble = $this->useDouble && $this->player->canUseDouble();

            // Save directly to DB via state machine and broadcast updated game state
            $stateMachine->submitPlayerAnswer(
                $this->player->id,
                $answerToSubmit,
                $shouldDouble
            );
            $stateMachine->broadcast();

            // Broadcast the answer submission to GM
            safe_broadcast(new PlayerAnswerSubmitted(
                $this->game,
                $this->player,
                $answerToSubmit,
                $shouldDouble
            ));

            $this->submittedAnswer = $answerToSubmit;
            $this->hasSubmitted = true;
            $this->answerText = '';
            $this->useDouble = false;
            $this->submitError = null;
            
            // Refresh local state immediately
            $this->loadCurrentState();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Player submission failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
        }
    }

    private function getStateMachine(): GameStateMachine
    {
        return new GameStateMachine($this->game);
    }

    public function getTitle(): string
    {
        return $this->game->name;
    }

    public function with(): array
    {
        $this->game->load(['players' => fn($q) => $q->orderBy('position')]);
        $currentRound = $this->game->currentRoundModel();
        $turnOrder = $this->game->getTurnOrderForRound($this->game->current_round);

        $myTurnPosition = null;
        foreach ($turnOrder as $index => $p) {
            if ($p->id === $this->player->id) {
                $myTurnPosition = $index + 1;
                break;
            }
        }

        // Use service for active players
        $connectionService = app(PlayerConnectionService::class);
        $activePlayers = $connectionService->getActivePlayers($this->game);

        $submittedPlayerIds = [];
        $timedOutPlayerIds = [];
        $myAnswerWasDoubled = false;
        if ($currentRound) {
            $roundAnswers = PlayerAnswer::where('round_id', $currentRound->id)->get(['player_id', 'was_doubled', 'input_text']);
            $submittedPlayerIds = $roundAnswers->pluck('player_id')->all();
            $timedOutPlayerIds = $roundAnswers
                ->filter(fn($a) => $a->input_text === 'Timed Out')
                ->pluck('player_id')
                ->all();
            $mine = $roundAnswers->firstWhere('player_id', $this->player->id);
            $myAnswerWasDoubled = (bool) ($mine?->was_doubled ?? false);
        }

        $isMyTurn = (bool) ($this->currentTurnPlayerId && $this->currentTurnPlayerId === $this->player->id);

        // Prevent spoiling the player's current-round score before the Scoring phase
        $displayedScore = (int) $this->player->total_score;
        if ($currentRound && in_array($this->roundStatus, ['intro', 'collecting', 'revealing', 'friction'], true)) {
            $displayedScore = (int) $this->player->playerAnswers()
                ->whereHas('round', fn($q) => $q->where('game_id', $this->game->id)->where('id', '!=', $currentRound->id))
                ->sum('points_awarded');
        }

        return [
            'currentRound' => $currentRound,
            'turnOrder' => $turnOrder,
            'myTurnPosition' => $myTurnPosition,
            'activePlayers' => $activePlayers,
            'submittedPlayerIds' => $submittedPlayerIds,
            'timedOutPlayerIds' => $timedOutPlayerIds,
            'myAnswerWasDoubled' => $myAnswerWasDoubled,
            'displayedScore' => $displayedScore,
            'isMyTurn' => $isMyTurn,
        ];
    }
}; ?>

<div class="min-h-screen flex flex-col text-white"
     @if(!$player->isRemoved())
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
        isRemoved: {{ $player->isRemoved() ? 'true' : 'false' }},

        init() {
            // Don't run heartbeats if player is removed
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

                const turnKey = (this.currentTurnPlayerId || '') + ':' + this.timerStartedAt;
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
                <span class="w-3 h-3 rounded-full shrink-0" style="background-color: {{ $player->color }}"></span>
                <span class="text-sm md:text-base font-bold text-white truncate">{{ $player->name }}</span>
            </div>

            <div class="shrink-0">
                <x-brand-logo size="text-xl md:text-2xl" />
            </div>

            <div class="flex items-center justify-end gap-3 flex-1">
                <div class="text-right">
                    <div class="text-[9px] fx-tabular uppercase font-bold text-slate-500 leading-none mb-0.5">Pts</div>
                    <div class="fx-tabular text-base md:text-lg font-extrabold text-white leading-none">{{ $displayedScore }}</div>
                </div>
                @if($player->canUseDouble())
                    <span class="fx-tabular bg-gold text-canvas px-2 py-0.5 rounded text-xs font-extrabold">2×</span>
                @endif
            </div>
        </div>
    </header>

    <main class="flex-1 w-full max-w-[76rem] mx-auto px-4 sm:px-6 lg:px-8 py-5 md:py-8 flex flex-col md:justify-center">
        @if($player->isRemoved())
            <div class="flex-1 flex flex-col items-center justify-center text-center py-8">
                <div class="fx-card p-6 w-full space-y-4">
                    <p class="fx-kicker !text-friction">Session Notice</p>
                    <h2 class="fx-display text-3xl text-white">You've Been Removed</h2>
                    <p class="text-sm text-slate-400">The Game Master moved you to the sideline.</p>
                    <a href="{{ route('player.join') }}" class="fx-btn fx-btn-ghost w-full !py-3">
                        Join Another Game
                    </a>
                </div>
            </div>

        @elseif($gameDeleted)
            <div class="flex-1 flex flex-col items-center justify-center text-center py-8">
                <div class="fx-card p-6 w-full space-y-4">
                    <p class="fx-kicker">Session Ended</p>
                    <h2 class="fx-display text-3xl text-white">Game Deleted</h2>
                    <p class="text-sm text-slate-400">This game was deleted by the host.</p>
                    <a href="{{ route('player.join') }}" class="fx-btn fx-btn-primary w-full !py-3">
                        Join Another Game
                    </a>
                </div>
            </div>

        @elseif(($gameStatus === 'draft' || $gameStatus === 'ready') && $wasInActiveGame)
            <div class="flex-1 flex flex-col items-center justify-center text-center py-8">
                <div class="fx-card p-6 w-full space-y-4">
                    <p class="fx-kicker !text-gold">Session Reset</p>
                    <h2 class="fx-display text-3xl text-white">Game Ended</h2>
                    <p class="text-sm text-slate-400">The Game Master has ended or reset this game.</p>
                    <div class="space-y-2.5 pt-2">
                        <a href="{{ route('player.join') }}" class="fx-btn fx-btn-primary w-full !py-3">Join Another Game</a>
                        <button wire:click="$refresh" class="fx-btn fx-btn-ghost w-full !py-3">Try Reconnect</button>
                    </div>
                </div>
            </div>

        @elseif($gameStatus === 'draft' || $gameStatus === 'ready')
            <!-- Lobby Waiting (1-col top-flow on phones, balanced 2-col centered console on tablet/PC) -->
            <div class="grid grid-cols-1 md:grid-cols-12 gap-4 md:gap-6 items-stretch">
                <div class="md:col-span-7 flex flex-col gap-4 md:gap-5">
                    <div class="fx-card p-6 md:p-10 text-center flex-1 flex flex-col items-center justify-center space-y-3">
                        <div class="flex items-center justify-center gap-2">
                            <span class="fx-badge bg-safe/10 text-safe border border-safe/35">● Connected</span>
                            @if($game->join_code)
                                <span class="fx-badge bg-surface-elev text-slate-300 border border-white/10">{{ $game->join_code }}</span>
                            @endif
                        </div>
                        <h1 class="fx-display text-3xl md:text-5xl text-white leading-none pt-1">You're In</h1>
                        <p class="text-sm md:text-lg text-slate-200 font-semibold">{{ $game->name }}</p>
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
                            <!-- Top axis labels -->
                            <div class="flex items-end gap-1.5 fx-tabular text-[10px] sm:text-xs font-bold leading-none">
                                <div class="flex items-center justify-between" style="flex: {{ $safeFlex }} 1 0%">
                                    <span class="text-slate-400">#1 <span class="text-safe/80">+1</span></span>
                                    <span class="text-safe">#{{ $topCount }} +{{ $topCount }}</span>
                                </div>
                                <div class="text-center text-friction" style="flex: {{ $frictionFlex }} 1 0%">
                                    #{{ $topCount + 1 }}–#{{ $maxCount }}
                                </div>
                            </div>

                            <!-- Equal-height numbered cells + Friction cliff -->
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

                            <!-- Bottom zone captions -->
                            <div class="flex items-center gap-1.5 text-[10px] sm:text-[11px] leading-none">
                                <div class="text-slate-400 truncate" style="flex: {{ $safeFlex }} 1 0%">
                                    Aim deeper toward #{{ $topCount }} for more points
                                </div>
                                <div class="text-center text-friction/90 font-semibold uppercase tracking-wider text-[9px] sm:text-[10px]" style="flex: {{ $frictionFlex }} 1 0%">
                                    Friction
                                </div>
                            </div>
                        </div>

                        <!-- Compact secondary rule pills -->
                        <div class="grid grid-cols-2 gap-2.5 pt-1">
                            <div class="fx-subcard px-3 py-2.5 text-left">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-xs font-bold text-slate-200">Not on List</span>
                                    <span class="fx-tabular text-xs sm:text-sm font-extrabold text-friction">{{ $game->not_on_list_penalty }} pts</span>
                                </div>
                                <p class="text-[10px] sm:text-[11px] text-slate-400 mt-0.5">Outside top {{ $maxCount }}</p>
                            </div>
                            <div class="bg-[#231d0f] border border-gold/40 rounded-lg px-3 py-2.5 text-left">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-xs font-bold text-slate-200">{{ $game->doubles_per_player }} {{ \Illuminate\Support\Str::plural('Double', $game->doubles_per_player) }}</span>
                                    <span class="fx-tabular text-xs sm:text-sm font-extrabold text-gold">{{ $game->double_multiplier }}×</span>
                                </div>
                                <p class="text-[10px] sm:text-[11px] text-slate-400 mt-0.5">Doubles pts or penalty</p>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="md:col-span-5 fx-card p-4 md:p-6 flex flex-col gap-3.5">
                    <div class="flex items-center justify-between">
                        <span class="fx-kicker">Players In Lobby</span>
                        <span class="fx-tabular text-xs md:text-sm font-bold text-signal">{{ $activePlayers->count() }} joined</span>
                    </div>
                    <div class="space-y-2 flex-1">
                        @foreach($activePlayers as $p)
                            <div class="fx-subcard px-3.5 py-2.5 md:py-3 flex items-center justify-between gap-2 {{ $p->id === $player->id ? 'border-signal/50 bg-signal/[0.07]' : '' }}">
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <span class="w-2.5 h-2.5 md:w-3 md:h-3 rounded-full shrink-0" style="background-color: {{ $p->color }}"></span>
                                    <span class="text-sm md:text-base font-bold text-white truncate">{{ $p->name }}</span>
                                </div>
                                @if($p->id === $player->id)
                                    <span class="fx-tabular text-[10px] md:text-xs font-bold uppercase text-signal shrink-0">You</span>
                                @endif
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
                            <p class="text-sm text-slate-300 leading-relaxed">Name items closer to <strong class="text-white">#{{ $game->top_answers_count }}</strong> for higher points (+1 to +{{ $game->top_answers_count }}).</p>
                        </div>

                        <div class="fx-friction-card p-4 sm:p-5 space-y-1.5">
                            <span class="fx-kicker !text-friction">Friction Zone (#{{ $game->top_answers_count + 1 }}–#{{ $game->max_answers_per_category }})</span>
                            <p class="text-sm text-slate-200 leading-relaxed">Overshooting costs <strong class="text-friction">{{ $game->friction_penalty }} points</strong>.</p>
                        </div>

                        <div class="bg-[#231d0f] border border-gold/45 rounded-lg p-4 sm:p-5 space-y-1.5">
                            <span class="fx-kicker !text-gold">{{ $game->double_multiplier }}× Double</span>
                            <p class="text-sm text-slate-300 leading-relaxed">Doubles your points — or your Friction penalty.</p>
                        </div>
                    </div>

                    <p class="text-center fx-kicker pt-2">Round 1 starting shortly...</p>
                </div>

            @elseif($roundStatus === 'intro')
                <div class="flex-1 flex flex-col items-center justify-center text-center gap-3.5 pt-4 pb-16">
                    <span class="fx-badge bg-surface-elev text-signal border border-white/10">
                        Round {{ $currentRoundNumber }} / {{ $game->total_rounds }}
                    </span>
                    <h1 class="fx-display text-4xl text-white leading-tight">{{ $currentRound->category->title }}</h1>
                    @if($currentRound->category->attribution)
                        <span class="fx-badge bg-surface border border-white/15 text-signal">{{ $currentRound->category->attribution }}</span>
                    @endif
                    @if($currentRound->category->description)
                        <p class="text-sm text-slate-300 max-w-md leading-relaxed">{{ $currentRound->category->description }}</p>
                    @endif
                    <p class="fx-kicker text-signal mt-4">Get ready to answer...</p>
                </div>

            @elseif($roundStatus === 'collecting')
                <div class="space-y-4">
                    <!-- Category Header Card -->
                    <div class="fx-card p-4 sm:p-5 text-center space-y-1.5">
                        <span class="fx-kicker">Round {{ $currentRoundNumber }} of {{ $game->total_rounds }}</span>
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

                    <!-- Prominent Turn & Timer Banner (100% Blade-rendered for reliable mobile sync) -->
                    @if(!$allAnswered)
                        @if($isMyTurn)
                            <div class="bg-signal/12 border-2 border-signal rounded-lg p-3.5 sm:px-5 flex items-center justify-between gap-3">
                                <div class="text-left min-w-0">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <span class="fx-badge bg-signal text-canvas">● It's Your Turn</span>
                                        @if($currentTurnIndex === 0)
                                            <span class="fx-badge bg-gold/20 text-gold border border-gold/40">First Up</span>
                                        @endif
                                    </div>
                                    <p class="text-xs sm:text-sm text-slate-200 mt-1">
                                        Aim close to #{{ $game->top_answers_count }} — avoid Friction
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
                                                <span class="text-xs font-medium text-slate-400">· You are #{{ $myTurnPosition }}</span>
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

                    <!-- Responsive 2-column body on tablet/PC, single-column natural flow on phones -->
                    <div class="grid grid-cols-1 md:grid-cols-12 gap-4 md:gap-5 items-stretch">
                        <!-- Answer Input / Submitted State -->
                        <div class="md:col-span-7 flex flex-col">
                            @if($hasSubmitted)
                                @php $didTimeOut = $submittedAnswer === 'Timed Out'; @endphp
                                <div class="flex-1 rounded-lg p-6 text-center flex flex-col items-center justify-center space-y-2.5 border {{ $didTimeOut ? 'bg-[#2a1219] border-friction/55' : 'bg-safe/10 border-safe/40' }}">
                                    <div class="flex items-center justify-center gap-2">
                                        @if($didTimeOut)
                                            <span class="fx-badge bg-friction text-white">⏱ Timed Out</span>
                                        @else
                                            <span class="fx-badge bg-safe text-canvas">✓ Locked In</span>
                                        @endif
                                        @if($myAnswerWasDoubled)
                                            <span class="fx-badge bg-gold text-canvas">{{ $game->double_multiplier }}× Double</span>
                                        @endif
                                    </div>
                                    <p class="text-2xl sm:text-3xl font-extrabold text-white break-words">
                                        {{ $didTimeOut ? 'No Answer Submitted' : '"' . $submittedAnswer . '"' }}
                                    </p>
                                    <p class="text-xs sm:text-sm text-slate-400">
                                        @if($didTimeOut)
                                            Time expired ({{ $game->not_on_list_penalty }} pts) — waiting for remaining players...
                                        @elseif(count($submittedPlayerIds) >= count($turnOrder))
                                            All answers in — waiting for reveal...
                                        @else
                                            {{ count($submittedPlayerIds) }} of {{ count($turnOrder) }} players locked in
                                        @endif
                                    </p>
                                </div>
                            @else
                                <div class="flex-1 fx-card p-4 sm:p-5 flex flex-col justify-between gap-4 {{ $isMyTurn ? 'border-signal/60' : '' }}">
                                    <div class="space-y-3.5">
                                        <div>
                                            <div class="flex items-center justify-between gap-2 mb-1.5">
                                                <label class="block fx-kicker">Your Answer</label>
                                                @if($isMyTurn)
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

                                        @if($player->canUseDouble())
                                            <label class="flex items-center justify-between gap-3 cursor-pointer bg-gold/10 border border-gold/35 rounded-lg px-3.5 py-2.5">
                                                <div>
                                                    <div class="text-sm font-bold text-gold">Activate {{ $game->double_multiplier }}× Double</div>
                                                    <div class="text-[11px] text-slate-400">Doubles points or Friction penalty</div>
                                                </div>
                                                <input type="checkbox"
                                                       wire:model="useDouble"
                                                       class="w-5 h-5 rounded bg-canvas border-gold/60 text-gold focus:ring-0 cursor-pointer">
                                            </label>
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

                        <!-- Live Answer Order & Lock-In Progress -->
                        <div class="md:col-span-5 fx-card p-4 sm:p-5 flex flex-col gap-2.5">
                            <div class="flex items-center justify-between">
                                <span class="fx-kicker">Turn Order</span>
                                <span class="fx-tabular text-xs font-bold text-slate-400">{{ count($submittedPlayerIds) }}/{{ count($turnOrder) }} In</span>
                            </div>
                            <div class="space-y-1.5 flex-1">
                                @foreach($turnOrder as $index => $p)
                                    @php
                                        $isCurrent = $p->id === $currentTurnPlayerId;
                                        $isLocked = in_array($p->id, $submittedPlayerIds, true);
                                        $isTimedOut = in_array($p->id, $timedOutPlayerIds, true);
                                    @endphp
                                    <div class="fx-subcard px-3 py-2 flex items-center justify-between gap-2 {{ $isCurrent ? 'border-signal/70 bg-signal/[0.10]' : '' }}">
                                        <div class="flex items-center gap-2.5 min-w-0">
                                            <span class="fx-tabular text-[11px] font-bold text-slate-500 w-4 shrink-0">{{ $index + 1 }}.</span>
                                            <span class="w-2.5 h-2.5 rounded-full shrink-0" style="background-color: {{ $p->color }}"></span>
                                            <span class="text-sm font-semibold text-white truncate">
                                                {{ $p->name }}@if($p->id === $player->id) <span class="text-xs text-slate-400 font-normal">(You)</span>@endif
                                            </span>
                                        </div>
                                        @if($isTimedOut)
                                            <span class="fx-tabular text-[10px] font-bold uppercase text-friction shrink-0">⏱ Timed Out</span>
                                        @elseif($isLocked)
                                            <span class="fx-tabular text-[10px] font-bold uppercase text-safe shrink-0">✓ Locked</span>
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

                    <div class="fx-card p-6 w-full space-y-2">
                        <p class="fx-kicker">Your Answer</p>
                        @if($submittedAnswer)
                            <div class="text-2xl font-extrabold text-white break-words">"{{ $submittedAnswer }}"</div>
                        @else
                            <p class="text-base text-slate-500">No answer submitted</p>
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
                        <span class="fx-kicker">Current Score</span>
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
                    <span class="fx-kicker">Your Final Score</span>
                </div>

                <div class="fx-card p-4 w-full space-y-2">
                    <p class="fx-kicker mb-1">Leaderboard</p>
                    @foreach($game->players->sortByDesc('total_score')->values() as $index => $p)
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

                <a href="{{ route('player.join') }}" class="fx-btn fx-btn-primary w-full !py-3">
                    Join Another Game
                </a>
            </div>
        @endif
    </main>
</div>
