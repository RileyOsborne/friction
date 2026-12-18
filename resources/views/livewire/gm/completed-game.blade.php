<?php

use App\Models\Game;
use Livewire\Volt\Component;

new class extends Component {
    public Game $game;

    public function with(): array
    {
        return [
            'players' => $this->game->players->filter(fn($p) => $p->isActive())->sortByDesc('total_score')->values(),
        ];
    }
}; ?>

<div class="fx-card p-6 sm:p-8 text-center">
    <p class="fx-kicker mb-1">Final Results</p>
    <h2 class="fx-display text-4xl text-white mb-6">Game Complete</h2>
    <div class="flex flex-wrap justify-center gap-3 max-w-4xl mx-auto">
        @foreach($players as $index => $player)
            <div class="fx-subcard p-4 min-w-[10.5rem] flex-1 max-w-[14rem] {{ $index === 0 ? 'border-gold/60 bg-gold/[0.06]' : '' }}">
                <div class="flex items-center justify-center gap-2 mb-1">
                    <span class="w-2.5 h-2.5 rounded-full" style="background-color: {{ $player->color }}"></span>
                    <span class="text-sm font-bold text-white truncate">
                        @if($index === 0) ★ @endif {{ $player->name }}
                    </span>
                </div>
                <div class="fx-tabular text-3xl font-extrabold {{ $index === 0 ? 'text-gold' : 'text-white' }} mt-1">{{ $player->total_score }}</div>
                <div class="fx-kicker mt-1">#{{ $index + 1 }} Place</div>
            </div>
        @endforeach
    </div>
</div>
