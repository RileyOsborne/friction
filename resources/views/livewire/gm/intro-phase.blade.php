<?php

use App\Models\Game;
use App\Models\Round;
use App\Models\RoundDouble;
use App\Services\GameStateMachine;
use Livewire\Attributes\On;
use Livewire\Volt\Component;

new class extends Component {
    public Game $game;
    public Round $currentRound;

    #[On('echo:game.{game.id},.state.updated')]
    #[On('echo:game.{game.id},.team.huddle.updated')]
    public function syncDoubles(): void
    {
        $this->game->refresh();
        $this->currentRound->refresh();
    }

    public function togglePlayerDouble(string $playerId): void
    {
        $stateMachine = new GameStateMachine($this->game);
        $stateMachine->toggleRoundDouble($playerId);
        $stateMachine->broadcast();
        $this->currentRound->refresh();
    }

    public function startCollecting(): void
    {
        $this->dispatch('transition-to-collecting');
    }

    public function with(): array
    {
        $armedPlayerIds = RoundDouble::where('round_id', $this->currentRound->id)
            ->pluck('player_id')
            ->all();

        $activePlayers = $this->game->players
            ->filter(fn ($p) => $p->isActive())
            ->sortBy('position')
            ->values();

        return [
            'activePlayers' => $activePlayers,
            'armedPlayerIds' => $armedPlayerIds,
            'armedCount' => count($armedPlayerIds),
            'isTeamMode' => $this->game->isTeamMode(),
            'isBlindMode' => $this->game->isBlindMode(),
        ];
    }
}; ?>

<div class="fx-card p-6 sm:p-8 text-center flex flex-col items-center justify-center min-h-[280px]" wire:poll.2s="syncDoubles">
    <div class="max-w-2xl space-y-3 w-full">
        <p class="fx-kicker">Round {{ $game->current_round }} Preview</p>
        <h2 class="fx-display text-3xl sm:text-4xl text-white leading-tight">{{ $currentRound->category->title }}</h2>
        @if($currentRound->category->attribution)
            <div>
                <span class="fx-badge bg-surface-elev border border-white/15 text-signal">{{ $currentRound->category->attribution }}</span>
            </div>
        @endif
        @if($currentRound->category->description)
            <p class="text-sm text-slate-300">{{ $currentRound->category->description }}</p>
        @endif

        <!-- Live Intro 2x Double Lock-In (All Game Modes) -->
        <div class="pt-3">
            <div class="fx-subcard p-4 space-y-3 text-left">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <span class="fx-kicker !text-gold">{{ $game->double_multiplier }}× Double Lock-In</span>
                        <p class="text-xs text-slate-400 mt-0.5">
                            @if($isTeamMode)
                                Teams vote on their devices (or click a team below) — locks once Answer Collection starts.
                            @else
                                Players choose on their devices (or click a player below) — locks once Answer Collection starts.
                            @endif
                        </p>
                    </div>
                    <span class="fx-badge {{ $armedCount > 0 ? 'bg-gold/15 text-gold border border-gold/40' : 'bg-surface text-slate-400 border border-white/10' }}">
                        {{ $armedCount }} Armed
                    </span>
                </div>

                @if($activePlayers->isNotEmpty())
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        @foreach($activePlayers as $p)
                            @php
                                $isArmed = in_array($p->id, $armedPlayerIds, true);
                                $remaining = $p->doublesRemaining();
                                $canToggle = $isArmed || $remaining > 0;
                            @endphp
                            <button type="button"
                                    wire:key="intro-double-{{ $p->id }}"
                                    wire:click="togglePlayerDouble('{{ $p->id }}')"
                                    @disabled(!$canToggle)
                                    class="px-3 py-2 rounded-md border flex items-center justify-between gap-2 transition text-left {{ $isArmed ? 'bg-gold text-canvas border-gold font-extrabold cursor-pointer' : ($canToggle ? 'bg-canvas/80 border-white/15 text-white hover:border-gold/55 cursor-pointer' : 'bg-canvas/40 border-white/10 text-slate-500 opacity-60 cursor-not-allowed') }}">
                                <div class="flex items-center gap-2 min-w-0">
                                    <span class="w-2.5 h-2.5 rounded-full shrink-0" style="background-color: {{ $isArmed ? '#090B10' : $p->color }}"></span>
                                    <span class="text-sm font-bold truncate">{{ $p->name }}</span>
                                </div>
                                <span class="fx-tabular text-[11px] font-extrabold uppercase shrink-0 {{ $isArmed ? 'text-canvas' : ($canToggle ? 'text-slate-400' : 'text-slate-600') }}">
                                    @if($isArmed)
                                        ✓ {{ $game->double_multiplier }}× Armed
                                    @elseif($remaining > 0)
                                        {{ $remaining }} left
                                    @else
                                        Used
                                    @endif
                                </span>
                            </button>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        <div class="pt-4">
            <button wire:click="startCollecting" class="fx-btn fx-btn-primary !px-6 !py-3 !text-sm">
                Lock Doubles &amp; Start Answer Collection &rarr;
            </button>
        </div>
    </div>
</div>
