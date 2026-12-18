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

    // State driven by broadcasts (single source of truth)
    public ?string $gameStatus = null;
    public ?int $currentRoundNumber = null;
    public ?string $roundStatus = null;
    public bool $timerRunning = false;
    public ?int $timerStartedAt = null;
    public int $thinkingTime = 30;
    public bool $showRules = false;

    // Turn tracking
    public ?string $currentTurnPlayerId = null;
    public ?string $currentTurnPlayerName = null;
    public ?int $currentTurnIndex = null;
    public ?string $timerMode = null; // 'countdown' or 'countup'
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

    #[On('echo:game.{game.id},game.deleted')]
    public function handleGameDeleted(array $data): void
    {
        $this->gameDeleted = true;
    }

    #[On('echo:game.{game.id},state.updated')]
    public function handleStateUpdate(array $data): void
    {
        // Update local state from broadcast (single source of truth)
        $this->gameStatus = $data['gameStatus'] ?? $this->gameStatus;
        $this->currentRoundNumber = $data['currentRound'] ?? $this->currentRoundNumber;
        $this->roundStatus = $data['roundStatus'] ?? $this->roundStatus;
        $this->timerRunning = $data['timerRunning'] ?? false;
        $this->timerStartedAt = $data['timerStartedAt'] ?? null;
        $this->thinkingTime = $data['thinkingTime'] ?? 30;
        $this->showRules = $data['showRules'] ?? false;

        // Turn tracking
        $this->currentTurnPlayerId = $data['currentTurnPlayerId'] ?? null;
        $this->currentTurnPlayerName = $data['currentTurnPlayerName'] ?? null;
        $this->currentTurnIndex = $data['currentTurnIndex'] ?? null;
        $this->timerMode = $data['timerMode'] ?? null;
        $this->allAnswered = $data['allAnswered'] ?? false;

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

        // Initialize state from database
        $this->gameStatus = $this->game->status;
        $this->currentRoundNumber = $this->game->current_round;
        $this->showRules = (bool) $this->game->show_rules;
        $this->timerRunning = (bool) $this->game->timer_running;
        $this->timerStartedAt = $this->game->timer_started_at?->timestamp;
        $this->thinkingTime = $this->game->thinking_time;

        // Track if we've ever been in an active game
        if ($this->gameStatus === 'playing') {
            $this->wasInActiveGame = true;
        }

        $currentRound = $this->game->currentRoundModel();
        if ($currentRound) {
            $this->roundStatus = $currentRound->status;
        }

        // Only check submission state if player is active
        if (!$this->player->isRemoved()) {
            $this->checkSubmissionState();
        }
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
        if ($this->hasSubmitted || empty(trim($this->answerText))) {
            return;
        }

        try {
            $answerToSubmit = trim($this->answerText);

            // Save directly to DB via state machine
            $this->getStateMachine()->submitPlayerAnswer(
                $this->player->id,
                $answerToSubmit,
                $this->useDouble && $this->player->canUseDouble()
            );

            // Broadcast the answer submission to GM
            safe_broadcast(new PlayerAnswerSubmitted(
                $this->game,
                $this->player,
                $answerToSubmit,
                $this->useDouble && $this->player->canUseDouble()
            ));

            $this->submittedAnswer = $answerToSubmit;
            $this->hasSubmitted = true;
            $this->answerText = '';
            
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

        return [
            'currentRound' => $currentRound,
            'turnOrder' => $turnOrder,
            'myTurnPosition' => $myTurnPosition,
            'activePlayers' => $activePlayers,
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
        thinkingTime: @entangle('thinkingTime'),
        timerMode: @entangle('timerMode'),
        currentTurnPlayerId: @entangle('currentTurnPlayerId'),
        allAnswered: @entangle('allAnswered'),
        answerText: @entangle('answerText'),
        timerSeconds: 0,
        heartbeatInterval: null,
        timerInterval: null,
        playerId: '{{ $player->id }}',
        isRemoved: {{ $player->isRemoved() ? 'true' : 'false' }},

        // Event listener moved to Alpine init
        init() {
            window.addEventListener('answer-submitted', () => {
                this.answerText = '';
            });

            // Don't run heartbeats if player is removed
            if (this.isRemoved) return;

            const sessionToken = '{{ $sessionToken }}';

            // Heartbeat function - keeps player connected
            const sendHeartbeat = () => {
                fetch('/api/player/heartbeat', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ token: sessionToken })
                }).catch(() => {});
            };

            // Send heartbeat every 5 seconds (timeout is 15 seconds)
            sendHeartbeat();
            this.heartbeatInterval = setInterval(sendHeartbeat, 5000);

            // Disconnect function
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

            // Handle visibility change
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

            // Watch for timer state changes
            this.$watch('timerRunning', (running) => {
                this.updateTimerLogic();
            });
            this.$watch('timerMode', () => {
                this.updateTimerLogic();
            });
            this.$watch('timerStartedAt', () => {
                this.updateTimerLogic();
            });
        },

        updateTimerLogic() {
            clearInterval(this.timerInterval);

            if (!this.timerRunning || !this.timerStartedAt) {
                this.timerSeconds = 0;
                return;
            }

            if (this.timerMode === 'countdown') {
                // Countdown mode - show seconds remaining
                this.updateCountdown();
                this.timerInterval = setInterval(() => this.updateCountdown(), 1000);
            } else if (this.timerMode === 'countup') {
                // Countup mode - show seconds elapsed
                this.updateCountup();
                this.timerInterval = setInterval(() => this.updateCountup(), 1000);
            }
        },

        updateCountdown() {
            if (this.timerStartedAt) {
                const now = Math.floor(Date.now() / 1000);
                const elapsed = now - this.timerStartedAt;
                this.timerSeconds = Math.max(0, this.thinkingTime - elapsed);
            }
        },

        updateCountup() {
            if (this.timerStartedAt) {
                const now = Math.floor(Date.now() / 1000);
                this.timerSeconds = now - this.timerStartedAt;
            }
        }
     }">
    <!-- Top Persistent Header -->
    <header class="h-14 bg-canvas/95 border-b border-white/10 px-4 sticky top-0 z-50">
        <div class="max-w-lg mx-auto h-full flex items-center justify-between gap-3">
            <div class="flex items-center gap-2 min-w-0 flex-1">
                <span class="w-2.5 h-2.5 rounded-full shrink-0" style="background-color: {{ $player->color }}"></span>
                <span class="text-sm font-bold text-white truncate">{{ $player->name }}</span>
            </div>

            <div class="shrink-0">
                <x-brand-logo size="text-xl" />
            </div>

            <div class="flex items-center justify-end gap-2.5 flex-1">
                <div class="text-right">
                    <div class="text-[9px] fx-tabular uppercase font-bold text-slate-500 leading-none mb-0.5">Pts</div>
                    <div class="fx-tabular text-base font-extrabold text-white leading-none">{{ $player->total_score }}</div>
                </div>
                @if($player->canUseDouble())
                    <span class="fx-tabular bg-gold text-canvas px-1.5 py-0.5 rounded text-[11px] font-extrabold">2×</span>
                @endif
            </div>
        </div>
    </header>

    <main class="flex-1 w-full max-w-lg mx-auto px-4 py-5 flex flex-col">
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
            <!-- Lobby Waiting -->
            <div class="flex-1 flex flex-col justify-center gap-5 py-4">
                <div class="fx-card p-6 text-center space-y-3">
                    <span class="fx-badge bg-safe/10 text-safe border border-safe/35">● Connected</span>
                    <h1 class="fx-display text-3xl text-white">You're In</h1>
                    <p class="text-sm text-slate-400">Waiting for the Game Master to start the match.</p>
                </div>

                <div class="fx-card p-4 space-y-3">
                    <div class="flex items-center justify-between">
                        <span class="fx-kicker">Players In Lobby</span>
                        <span class="fx-tabular text-xs font-bold text-slate-400">{{ $activePlayers->count() }}</span>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        @foreach($activePlayers as $p)
                            <div class="flex items-center gap-2 px-3 py-1.5 rounded-md text-xs font-bold border {{ $p->id === $player->id ? 'bg-signal/15 border-signal/50 text-white' : 'bg-surface-elev border-white/10 text-slate-300' }}">
                                <span class="w-2 h-2 rounded-full" style="background-color: {{ $p->color }}"></span>
                                <span>{{ $p->name }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>

        @elseif($gameStatus === 'playing' && $currentRound)
            @if($showRules)
                <div class="flex-1 flex flex-col justify-center gap-4 py-4">
                    <div class="text-center">
                        <p class="fx-kicker mb-1">Match Briefing</p>
                        <h1 class="fx-display text-3xl text-white">How to Play</h1>
                    </div>

                    <div class="fx-card p-4 space-y-1">
                        <span class="fx-kicker text-safe">Top {{ $game->top_answers_count }}</span>
                        <p class="text-sm text-slate-300">Name items closer to <strong class="text-white">#{{ $game->top_answers_count }}</strong> for higher points (+1 to +{{ $game->top_answers_count }}).</p>
                    </div>

                    <div class="fx-friction-card p-4 space-y-1">
                        <span class="fx-kicker !text-friction">Friction Zone (#{{ $game->top_answers_count + 1 }}–#{{ $game->max_answers_per_category }})</span>
                        <p class="text-sm text-slate-200">Overshooting costs <strong class="text-friction">{{ $game->friction_penalty }} points</strong>.</p>
                    </div>

                    <div class="bg-[#231d0f] border border-gold/45 rounded-lg p-4 space-y-1">
                        <span class="fx-kicker !text-gold">{{ $game->double_multiplier }}× Double</span>
                        <p class="text-sm text-slate-300">Doubles your points — or your Friction penalty.</p>
                    </div>

                    <p class="text-center fx-kicker mt-2">Round 1 starting shortly...</p>
                </div>

            @elseif($roundStatus === 'intro')
                <div class="flex-1 flex flex-col items-center justify-center text-center gap-4 py-8">
                    <span class="fx-badge bg-surface-elev text-signal border border-white/10">
                        Round {{ $currentRoundNumber }} / {{ $game->total_rounds }}
                    </span>
                    <h1 class="fx-display text-4xl text-white leading-tight">{{ $currentRound->category->title }}</h1>
                    @if($currentRound->category->description)
                        <p class="text-sm text-slate-400 max-w-sm">{{ $currentRound->category->description }}</p>
                    @endif
                    <p class="fx-kicker text-signal mt-4">Get ready to answer...</p>
                </div>

            @elseif($roundStatus === 'collecting')
                <div class="flex-1 flex flex-col gap-3.5">
                    <div class="text-center">
                        <span class="fx-kicker">Round {{ $currentRoundNumber }} of {{ $game->total_rounds }}</span>
                        <h1 class="fx-display text-2xl sm:text-3xl text-white leading-tight mt-0.5">{{ $currentRound->category->title }}</h1>
                    </div>

                    <!-- Turn Timer Card -->
                    <template x-if="!allAnswered">
                        <div>
                            <!-- Countdown (First Player) -->
                            <div x-show="timerMode === 'countdown' && timerRunning" x-cloak
                                 class="bg-gold/10 border border-gold/40 rounded-lg p-4 text-center">
                                <span class="fx-badge bg-gold text-canvas mb-1">Thinking Time</span>
                                <div class="fx-tabular text-5xl font-extrabold leading-none mt-1" :class="timerSeconds <= 5 ? 'text-friction' : 'text-gold'">
                                    <span x-text="timerSeconds"></span><span class="text-2xl opacity-60">s</span>
                                </div>
                            </div>

                            <!-- Countup (My Turn) -->
                            <div x-show="timerMode === 'countup' && isMyTurn" x-cloak
                                 class="bg-signal/10 border-2 border-signal rounded-lg p-4 text-center">
                                <span class="fx-badge bg-signal text-canvas mb-1">● Your Turn</span>
                                <div class="fx-tabular text-5xl font-extrabold leading-none mt-1" :class="timerSeconds >= 20 ? 'text-friction' : (timerSeconds >= 10 ? 'text-gold' : 'text-white')">
                                    <span x-text="timerSeconds"></span><span class="text-2xl opacity-60">s</span>
                                </div>
                                <p class="text-xs text-slate-400 mt-1.5">Aim close to #{{ $game->top_answers_count }} — avoid Friction</p>
                            </div>

                            <!-- Waiting for another player -->
                            <div x-show="timerMode === 'countup' && !isMyTurn" x-cloak
                                 class="fx-card p-3.5 text-center">
                                <span class="fx-kicker">Waiting For</span>
                                <p class="text-lg font-bold text-white mt-0.5">{{ $currentTurnPlayerName ?? 'Next Player' }}</p>
                            </div>
                        </div>
                    </template>

                    <!-- Compact Answer Order Strip -->
                    <div class="fx-card p-3">
                        <p class="fx-kicker text-center mb-2">Answer Order</p>
                        <div class="flex flex-wrap justify-center gap-1.5">
                            @foreach($turnOrder as $index => $p)
                                @php $isCurrent = $p->id === $currentTurnPlayerId; @endphp
                                <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded text-xs font-bold border
                                    {{ $isCurrent ? 'bg-signal text-canvas border-signal' : ($p->id === $player->id ? 'bg-surface-elev text-white border-white/25' : 'bg-canvas text-slate-400 border-white/10') }}">
                                    <span class="w-2 h-2 rounded-full" style="background-color: {{ $isCurrent ? '#090B10' : $p->color }}"></span>
                                    <span>{{ $p->name }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <!-- Answer Input / Submitted State -->
                    <div class="mt-auto space-y-3 pt-2">
                        @if($hasSubmitted)
                            <div class="bg-safe/10 border border-safe/40 rounded-lg p-5 text-center space-y-2">
                                <span class="fx-badge bg-safe text-canvas">✓ Locked In</span>
                                <p class="text-2xl font-extrabold text-white break-words">"{{ $submittedAnswer }}"</p>
                                <p class="text-xs text-slate-400">Waiting for remaining players...</p>
                            </div>
                        @else
                            <div>
                                <label class="block fx-kicker mb-1.5">Your Answer</label>
                                <input type="text"
                                       wire:model.live="answerText"
                                       x-model="answerText"
                                       wire:keydown.enter="submitAnswer"
                                       placeholder="Type your answer..."
                                       autofocus
                                       class="fx-input text-center text-xl font-bold !py-3.5 border-white/20 focus:border-signal">
                            </div>

                            @if($player->canUseDouble())
                                <label class="flex items-center justify-between gap-3 cursor-pointer bg-gold/10 border border-gold/35 rounded-lg px-4 py-3">
                                    <div>
                                        <div class="text-sm font-bold text-gold">Activate {{ $game->double_multiplier }}× Double</div>
                                        <div class="text-[11px] text-slate-400">Doubles points or Friction penalty</div>
                                    </div>
                                    <input type="checkbox"
                                           wire:model="useDouble"
                                           class="w-5 h-5 rounded bg-canvas border-gold/60 text-gold focus:ring-0 cursor-pointer">
                                </label>
                            @endif

                            <button @click="$wire.submitAnswer()"
                                    :disabled="!answerText || answerText.trim().length === 0"
                                    class="fx-btn fx-btn-primary w-full !py-3.5 !text-sm">
                                Lock In Answer &rarr;
                            </button>
                        @endif
                    </div>
                </div>

            @elseif(in_array($roundStatus, ['revealing', 'friction']))
                <div class="flex-1 flex flex-col items-center justify-center text-center gap-5 py-8">
                    <div>
                        <span class="fx-kicker">Round {{ $currentRoundNumber }} · Reveal</span>
                        <h1 class="fx-display text-3xl text-white leading-tight mt-1">{{ $currentRound->category->title }}</h1>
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
                <div class="flex-1 flex flex-col items-center justify-center text-center gap-5 py-8">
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
