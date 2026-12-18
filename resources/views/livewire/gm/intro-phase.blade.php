<?php

use App\Models\Game;
use App\Models\Round;
use Livewire\Volt\Component;

new class extends Component {
    public Game $game;
    public Round $currentRound;

    public function startCollecting(): void
    {
        $this->dispatch('transition-to-collecting');
    }
}; ?>

<div class="fx-card p-8 sm:p-10 text-center flex flex-col items-center justify-center min-h-[280px]">
    <div class="max-w-xl space-y-3">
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
        <div class="pt-5">
            <button wire:click="startCollecting" class="fx-btn fx-btn-primary !px-6 !py-3 !text-sm">
                Start Answer Collection &rarr;
            </button>
        </div>
    </div>
</div>
