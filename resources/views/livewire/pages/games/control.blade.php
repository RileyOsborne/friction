<?php

use App\Models\Game;
use App\Models\Player;
use App\Models\Round;
use App\Services\GameStateMachine;
use Livewire\Volt\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\On;

new #[Layout('components.layouts.app')] #[Title('Game Master Control')] class extends Component {
    public Game $game;
    public ?Round $currentRound = null;
    protected ?GameStateMachine $stateMachine = null;

    public ?string $confirmingRemovePlayerId = null;
    public bool $showRestartModal = false;

    protected function getStateMachine(): GameStateMachine
    {
        if (!$this->stateMachine) {
            $this->stateMachine = new GameStateMachine($this->game);
        }
        return $this->stateMachine;
    }

    #[On('broadcast-state')]
    public function handleBroadcastState(): void
    {
        $state = $this->getStateMachine()->broadcast();
        $this->dispatch('game-state-updated', state: $state);
    }

    #[On('echo:game.{game.id},.player.answer.submitted')]
    public function handlePlayerAnswer(array $data): void
    {
        $this->refreshAll();
        $this->dispatch('gm-sync-answers');
    }

    #[On('echo:game.{game.id},.player.joined')]
    public function handlePlayerJoined(array $data): void
    {
        $this->refreshAll();
    }

    #[On('echo:game.{game.id},.player.left')]
    public function handlePlayerLeft(array $data): void
    {
        $this->refreshAll();
    }

    #[On('player-answer-updated')]
    #[On('state-updated')]
    public function refreshAll(): void
    {
        $this->game->refresh();
        $this->game->load(['players', 'rounds']);
        $this->syncTotalRoundsIfStale();
        $this->getStateMachine()->refresh();
        $this->loadCurrentState();
        $this->broadcastState();
    }

    public function mount(Game $game): void
    {
        abort_unless($game->user_id === auth()->id(), 403);
        $this->game = $game->load(['players', 'rounds.category.answers']);
        $this->syncTotalRoundsIfStale();
        $this->loadCurrentState();
    }

    protected function syncTotalRoundsIfStale(): void
    {
        $maxRound = (int) ($this->game->rounds->max('round_number') ?? 0);
        if ($maxRound > $this->game->total_rounds) {
            $this->game->update(['total_rounds' => $maxRound]);
            $this->game->refresh();
        }
    }

    public function loadCurrentState(): void
    {
        $this->currentRound = $this->game->rounds()
            ->where('round_number', $this->game->current_round)
            ->with(['category.answers', 'playerAnswers.player', 'playerAnswers.answer'])
            ->first();
    }

    #[On('rules-dismissed')]
    public function dismissRules(): void
    {
        $this->getStateMachine()->dismissRules();
        $this->refreshAll();
    }

    #[On('transition-to-collecting')]
    public function startCollecting(): void
    {
        $this->getStateMachine()->startCollecting();
        $this->refreshAll();
    }

    #[On('transition-to-reveal')]
    public function startRevealing(): void
    {
        $this->getStateMachine()->startRevealing();
        $this->refreshAll();
    }

    #[On('transition-to-scoring')]
    public function showScores(): void
    {
        $this->getStateMachine()->showScores();
        $this->refreshAll();
    }

    #[On('transition-to-next-round')]
    public function nextRound(): void
    {
        $hasMore = $this->getStateMachine()->nextRound();
        if ($hasMore) {
            $this->loadCurrentState();
        }
        $this->refreshAll();
    }

    #[On('transition-to-intro')]
    public function goBackToIntro(): void
    {
        $this->getStateMachine()->goBackToIntro();
        $this->refreshAll();
    }

    #[On('transition-to-revealing')]
    public function goBackToRevealing(): void
    {
        $this->getStateMachine()->goBackToRevealing();
        $this->refreshAll();
    }

    public function returnToSetup(): void
    {
        if ($this->game->isJoinLocked()) {
            return;
        }

        $this->getStateMachine()->returnToSetup();
        $this->redirect(route('games.show', $this->game));
    }

    #[On('open-restart-modal')]
    public function confirmRestartGame(): void
    {
        $this->showRestartModal = true;
    }

    public function cancelRestartGame(): void
    {
        $this->showRestartModal = false;
    }

    public function restartGame(): void
    {
        $this->showRestartModal = false;
        $this->getStateMachine()->restartGame();
        $this->redirect(route('games.show', $this->game));
    }

    public function toggleJoinOverlay(): void
    {
        $this->getStateMachine()->toggleJoinOverlay();
        $this->refreshAll();
    }

    public function broadcastState(): void
    {
        $state = $this->getStateMachine()->broadcast();
        $this->dispatch('game-state-updated', state: $state);
    }

    public function confirmRemovePlayer(string $playerId): void
    {
        $this->confirmingRemovePlayerId = $playerId;
    }

    #[On('confirm-remove-player')]
    public function handleConfirmRemovePlayer($playerId): void
    {
        $this->confirmingRemovePlayerId = $playerId;
    }

    public function cancelRemovePlayer(): void
    {
        $this->confirmingRemovePlayerId = null;
    }

    public function removePlayer(?string $playerId = null): void
    {
        $playerId = $playerId ?? $this->confirmingRemovePlayerId;
        $this->confirmingRemovePlayerId = null;

        $player = $this->game->players()->find($playerId);
        if ($player) {
            $player->update(['removed_at' => now()]);
            $this->refreshAll();
        }
    }

    public function restorePlayer(string $playerId): void
    {
        $player = $this->game->players()->find($playerId);
        if ($player) {
            $player->update(['removed_at' => null]);
            $this->refreshAll();
        }
    }

    public function with(): array
    {
        return [
            'activePlayers' => $this->game->players->filter(fn($p) => $p->isActive())->sortByDesc('total_score')->values(),
            'removedPlayers' => $this->game->players->filter(fn($p) => $p->isRemoved()),
            'answers' => $this->currentRound?->category->answers->sortBy('position') ?? collect(),
        ];
    }
}; ?>

<div class="min-h-screen flex flex-col" wire:poll.10s="refreshAll">
    <!-- Single Unified GM Cockpit Header -->
    <header class="h-14 px-4 sm:px-6 flex items-center justify-between gap-4 sticky top-0 z-40 bg-canvas/95 border-b border-white/10">
        <div class="flex items-center gap-3 sm:gap-4 min-w-0">
            <a href="{{ route('games.index') }}" class="shrink-0">
                <x-brand-logo size="text-xl" />
            </a>
            <span class="w-px h-5 bg-white/10 shrink-0 hidden sm:block"></span>
            <h1 class="text-sm font-bold text-white truncate hidden sm:block">{{ $game->name }}</h1>

            <div class="hidden md:flex items-center gap-1 ml-1">
                @for($i = 1; $i <= $game->total_rounds; $i++)
                    <div class="w-5 h-1.5 rounded-sm {{ $i < $game->current_round ? 'bg-safe' : ($i === $game->current_round ? 'bg-signal' : 'bg-surface-elev') }}"></div>
                @endfor
            </div>
            <span class="fx-tabular text-[11px] font-bold text-slate-400 shrink-0">
                RD {{ $game->current_round }}/{{ $game->total_rounds }}
            </span>
        </div>

        <div class="flex items-center gap-2 shrink-0">
            @if($game->join_code)
                <span class="fx-badge bg-surface-elev text-white border border-white/15 hidden md:inline-flex">
                    <span class="text-slate-400 font-medium normal-case tracking-normal">{{ preg_replace('#^https?://#', '', join_base_url()) }}/join</span>
                    <span class="w-px h-3 bg-white/15"></span>
                    <span class="text-signal">{{ $game->join_code }}</span>
                </span>
                <span class="fx-badge bg-surface-elev text-signal border border-white/15 inline-flex md:hidden">
                    {{ $game->join_code }}
                </span>
            @endif
            @if($game->status === 'playing')
                <button type="button"
                        wire:click="toggleJoinOverlay"
                        class="fx-btn !py-1.5 !px-3 {{ $game->show_join_overlay ? 'fx-btn-safe' : 'fx-btn-ghost border-signal/40 text-signal hover:text-white' }}">
                    {{ $game->show_join_overlay ? '← Resume Presentation' : 'Show Join QR' }}
                </button>
            @endif
            <a href="{{ route('games.present', $game) }}" target="friction-presentation" class="fx-btn fx-btn-primary !py-1.5 !px-3">
                Present
            </a>
            <button type="button" wire:click="confirmRestartGame" class="fx-btn fx-btn-ghost hover:!border-friction/50 hover:!text-friction !py-1.5 !px-3">
                Restart Game
            </button>
        </div>
    </header>

    @if($game->show_join_overlay)
        <div class="bg-signal/15 border-b border-signal/40 px-4 sm:px-6 py-2.5">
            <div class="max-w-[105rem] mx-auto flex flex-wrap items-center justify-between gap-2 text-xs sm:text-sm">
                <div class="flex items-center gap-2 text-white font-semibold">
                    <span class="fx-badge bg-signal text-canvas">Join QR Active</span>
                    <span>Presentation is temporarily showing the Join screen (joining unlocked for reconnects / late players).</span>
                </div>
                <button type="button" wire:click="toggleJoinOverlay" class="fx-btn fx-btn-safe !py-1 !px-3 !text-xs">
                    &larr; Resume Round {{ $game->current_round }}
                </button>
            </div>
        </div>
    @endif

    <main class="flex-1 w-full max-w-[105rem] mx-auto px-4 sm:px-6 lg:px-8 xl:px-10 py-6 flex flex-col justify-center">
        <div class="grid grid-cols-1 lg:grid-cols-[1fr_20rem] gap-5 items-stretch">
        <!-- Main Cockpit Column -->
        <div class="min-w-0 space-y-4">
            <div>
                @if($game->status === 'completed')
                    <livewire:gm.completed-game :game="$game" />
                @else
                    @if($game->show_rules)
                        <livewire:gm.rules-phase :game="$game" />
                    @elseif($currentRound?->status === 'intro')
                        <livewire:gm.intro-phase :game="$game" :currentRound="$currentRound" />
                    @elseif($currentRound?->status === 'collecting')
                        <livewire:gm.collecting-phase :game="$game" :currentRound="$currentRound" :key="'collect-'.$currentRound->id" />
                    @elseif(in_array($currentRound?->status, ['revealing', 'friction']))
                        <livewire:gm.revealing-phase :game="$game" :currentRound="$currentRound" :key="'reveal-'.$currentRound->id" />
                    @elseif($currentRound?->status === 'scoring')
                        <livewire:gm.scoring-phase :game="$game" :currentRound="$currentRound" :key="'score-'.$currentRound->id" />
                    @endif
                @endif
            </div>

            <!-- Compact GM Answer Reference Matrix (also visible on Intro so GM can clarify answer format!) -->
            @if($currentRound && in_array($currentRound->status, ['intro', 'collecting', 'revealing', 'friction']))
                <section class="fx-card p-4">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                        <span class="fx-kicker">GM Answer Key · {{ $currentRound->category->title }}</span>
                        <div class="flex items-center gap-3 fx-tabular text-[11px] font-bold">
                            <span class="text-safe">■ Top {{ $game->top_answers_count }}</span>
                            <span class="text-friction">■ Friction ({{ $game->friction_penalty }})</span>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-1.5">
                        @foreach($answers as $answer)
                            <div class="rounded-md px-2.5 py-2 border {{ $answer->is_friction ? 'bg-[#2a1219] border-friction/55' : 'bg-surface-elev border-white/15' }}">
                                <div class="flex items-center justify-between gap-1 mb-0.5">
                                    <span class="fx-tabular text-[10px] font-bold {{ $answer->is_friction ? 'text-friction' : 'text-slate-400' }}">#{{ $answer->position }}</span>
                                    <span class="fx-tabular text-[10px] font-bold {{ $answer->points > 0 ? 'text-safe' : 'text-friction' }}">{{ $answer->points > 0 ? '+' : '' }}{{ $answer->points }}</span>
                                </div>
                                <p class="text-xs font-semibold text-white truncate" title="{{ $answer->text }}">{{ $answer->text }}</p>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif
        </div>

        <!-- Right Rail: Live Leaderboard (stretches to match left column height) -->
        <aside class="fx-card p-4 flex flex-col">
            <div class="flex items-center justify-between mb-3.5">
                <div>
                    <p class="fx-kicker">Standings</p>
                    <h2 class="fx-display text-lg text-white mt-0.5">Leaderboard</h2>
                </div>
                <span class="w-2 h-2 rounded-full bg-safe"></span>
            </div>

            <div class="space-y-2">
                @foreach($activePlayers as $index => $player)
                    <div class="fx-subcard px-3 py-2.5 flex items-center justify-between gap-2 group">
                        <div class="flex items-center gap-2.5 min-w-0">
                            <span class="fx-tabular text-xs font-bold text-slate-500 w-4 shrink-0">{{ $index + 1 }}</span>
                            <span class="w-2.5 h-2.5 rounded-full shrink-0" style="background-color: {{ $player->color }}"></span>
                            <div class="min-w-0">
                                <div class="flex items-center gap-1.5">
                                    <span class="text-sm font-semibold text-white truncate">{{ $player->name }}</span>
                                    @if($player->doublesRemaining() > 0)
                                        <span class="fx-tabular text-[9px] font-bold px-1.5 py-0.5 rounded bg-gold/15 text-gold border border-gold/30 shrink-0">{{ $player->doublesRemaining() }}×2</span>
                                    @endif
                                </div>
                                <div class="text-[10px] text-slate-500">
                                    {{ $player->isGmCreated() ? 'GM Controlled' : ($player->isConnected() ? 'Connected' : 'Disconnected') }}
                                </div>
                            </div>
                        </div>

                        <div class="flex items-center gap-1.5 shrink-0">
                            <span class="fx-tabular text-lg font-extrabold text-white">{{ $player->total_score }}</span>
                            <button wire:click="confirmRemovePlayer('{{ $player->id }}')"
                                    title="Remove player"
                                    class="opacity-0 group-hover:opacity-100 text-slate-500 hover:text-friction transition p-1 cursor-pointer">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                                </svg>
                            </button>
                        </div>
                    </div>
                @endforeach
            </div>

            @if($removedPlayers->count() > 0)
                <div class="mt-4 pt-4 border-t border-white/10">
                    <p class="fx-kicker mb-2">Sideline</p>
                    <div class="space-y-1.5">
                        @foreach($removedPlayers as $player)
                            <div class="flex items-center justify-between py-1.5 px-2.5 rounded-md bg-canvas border border-white/[0.06]">
                                <span class="text-xs font-medium text-slate-500 line-through">{{ $player->name }}</span>
                                <button wire:click="restorePlayer('{{ $player->id }}')" class="text-[11px] font-bold uppercase tracking-wider text-signal hover:text-white cursor-pointer">Restore</button>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </aside>
        </div>
    </main>

    <!-- Restart Game Confirmation Modal -->
    @if($showRestartModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4" aria-modal="true">
            <div class="fixed inset-0 bg-black/80" wire:click="cancelRestartGame"></div>
            <div class="relative fx-card w-full max-w-md overflow-hidden">
                <div class="px-5 py-3.5 border-b border-white/10 bg-surface-elev flex items-center justify-between">
                    <h3 class="fx-display text-lg text-friction">Restart Game?</h3>
                    <button type="button" wire:click="cancelRestartGame" class="text-slate-400 hover:text-white text-xl leading-none cursor-pointer">&times;</button>
                </div>
                <div class="p-5 space-y-4">
                    <p class="text-sm text-slate-200 leading-relaxed">
                        Return to Game Setup with all <strong class="text-white">joined players, categories, and settings</strong> kept intact?
                    </p>
                    <p class="text-xs text-slate-400 leading-relaxed">
                        This clears all submitted answers, resets every player's score and doubles to 0, and re-opens the lobby so late players can join.
                    </p>
                    <div class="flex justify-end gap-2.5 pt-1">
                        <button type="button" wire:click="cancelRestartGame" class="fx-btn fx-btn-ghost">Cancel</button>
                        <button type="button" wire:click="restartGame" class="fx-btn fx-btn-danger">Restart Game</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- Remove Player Modal -->
    @if($confirmingRemovePlayerId)
        @php $playerToRemove = $this->game->players()->find($confirmingRemovePlayerId); @endphp
        @if($playerToRemove)
            <div class="fixed inset-0 z-50 flex items-center justify-center p-4">
                <div class="fixed inset-0 bg-black/75" wire:click="cancelRemovePlayer"></div>
                <div class="relative fx-card w-full max-w-sm overflow-hidden">
                    <div class="px-5 py-3.5 border-b border-white/10 bg-surface-elev">
                        <h3 class="fx-display text-lg text-friction">Remove Player?</h3>
                    </div>
                    <div class="p-5">
                        <p class="text-sm text-slate-300 mb-5">
                            Move <strong class="text-white">{{ $playerToRemove->name }}</strong> to the sideline? You can restore them anytime.
                        </p>
                        <div class="flex justify-end gap-2.5">
                            <button wire:click="cancelRemovePlayer" class="fx-btn fx-btn-ghost">Cancel</button>
                            <button wire:click="removePlayer" class="fx-btn fx-btn-danger">Remove</button>
                        </div>
                    </div>
                </div>
            </div>
        @endif
    @endif

    @script
    <script>
        let active = true;
        const gameId = '{{ $game->id }}';
        const channel = new BroadcastChannel('friction-game-' + gameId);
        window.frictionChannel = channel;

        const cleanup = () => {
            if (!active) return;
            active = false;
            try { channel.close(); } catch (e) {}
        };

        document.addEventListener('livewire:navigating', cleanup, { once: true });
        window.addEventListener('beforeunload', cleanup, { once: true });

        $wire.on('game-state-updated', (payload) => {
            if (!active) return;
            const state = Array.isArray(payload)
                ? (payload[0]?.state || payload[0])
                : (payload?.state || payload);
            if (state) channel.postMessage(state);
        });

        channel.onmessage = (event) => {
            if (!active) return;
            if (event.data && event.data.type === 'request-state') {
                $wire.handleBroadcastState();
            }
        };

        setTimeout(() => {
            if (active) $wire.handleBroadcastState();
        }, 250);
    </script>
    @endscript
</div>
