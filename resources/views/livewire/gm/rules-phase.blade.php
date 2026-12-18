<?php

use App\Models\Game;
use Livewire\Volt\Component;

new class extends Component {
    public Game $game;

    public function dismissRules(): void
    {
        $this->dispatch('rules-dismissed');
    }
}; ?>

<div class="fx-card p-8 sm:p-10 text-center flex flex-col items-center justify-center min-h-[280px]">
    <div class="max-w-lg space-y-4">
        <p class="fx-kicker">Pre-Game Briefing</p>
        <h2 class="fx-display text-4xl text-white leading-none">Rules on Presentation</h2>
        <p class="text-sm text-slate-400 leading-relaxed">
            Players are viewing the scoring guide and Friction Zone penalties on the presentation screen.
        </p>
        <div class="pt-4">
            <button wire:click="dismissRules" class="fx-btn fx-btn-safe !px-6 !py-3 !text-sm">
                Continue to Round 1 &rarr;
            </button>
        </div>
    </div>
</div>
