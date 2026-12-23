<?php

use App\Models\Game;
use App\Services\GameStatsService;
use Livewire\Volt\Component;

new class extends Component {
    public Game $game;

    public function requestRestart(): void
    {
        $this->dispatch('open-restart-modal');
    }

    public function with(): array
    {
        $stats = app(GameStatsService::class)->forGame($this->game);

        return [
            'players' => $this->game->players->filter(fn ($p) => $p->isActive())->sortByDesc('total_score')->values(),
            'stats' => $stats,
        ];
    }
}; ?>

<div class="space-y-4">
    <!-- Final Standings & End Game Actions -->
    <section class="fx-card p-6 sm:p-8 text-center space-y-6">
        <div>
            <p class="fx-kicker text-gold mb-1">Final Results</p>
            <h2 class="fx-display text-4xl text-white leading-none">Game Complete</h2>
        </div>

        <div class="flex flex-wrap justify-center gap-3 max-w-4xl mx-auto">
            @foreach($players as $index => $player)
                <div class="fx-subcard p-4 min-w-[10.5rem] flex-1 max-w-[14rem] {{ $index === 0 ? 'border-gold/60 bg-gold/[0.06]' : '' }}">
                    <div class="flex items-center justify-center gap-2 mb-1">
                        <span class="w-2.5 h-2.5 rounded-full shrink-0" style="background-color: {{ $player->color }}"></span>
                        <span class="text-sm font-bold text-white truncate">
                            @if($index === 0) ★ @endif {{ $player->name }}
                        </span>
                    </div>
                    <div class="fx-tabular text-3xl font-extrabold {{ $index === 0 ? 'text-gold' : 'text-white' }} mt-1">{{ $player->total_score }}</div>
                    <div class="fx-kicker mt-1">#{{ $index + 1 }} Place</div>
                </div>
            @endforeach
        </div>

        <div class="pt-4 border-t border-white/10 flex flex-wrap items-center justify-center gap-3">
            <a href="{{ route('games.index') }}" class="fx-btn fx-btn-primary !px-5 !py-2.5">
                &larr; End Game &amp; Back to Games
            </a>
            <button type="button" wire:click="requestRestart" class="fx-btn fx-btn-ghost !px-5 !py-2.5">
                Play Again (Restart)
            </button>
        </div>
    </section>

    <!-- Fun Match Awards -->
    @if(!empty($stats['awards']))
        <section class="fx-card p-5 space-y-3.5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <p class="fx-kicker text-gold">Post-Game Highlights</p>
                    <h3 class="fx-display text-xl text-white">Match Awards</h3>
                </div>
                <span class="fx-badge bg-surface-elev text-slate-300 border border-white/10">
                    {{ $stats['totals']['top10'] }}/{{ $stats['totals']['answers'] }} Top {{ $game->top_answers_count }} ({{ $stats['totals']['hit_rate'] }}%) · {{ $stats['totals']['friction'] }} Friction
                </span>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                @foreach($stats['awards'] as $award)
                    @php
                        $toneClasses = match ($award['tone']) {
                            'gold' => 'bg-[#231d0f] border-gold/45',
                            'friction' => 'bg-[#2a1219] border-friction/50',
                            'safe' => 'bg-safe/[0.07] border-safe/35',
                            default => 'bg-signal/[0.07] border-signal/35',
                        };
                        $badgeClasses = match ($award['tone']) {
                            'gold' => 'text-gold',
                            'friction' => 'text-friction',
                            'safe' => 'text-safe',
                            default => 'text-signal',
                        };
                    @endphp
                    <div class="rounded-lg border p-3.5 space-y-1.5 {{ $toneClasses }}">
                        <div class="flex items-center justify-between gap-2">
                            <span class="fx-kicker !text-[10px] {{ $badgeClasses }}">{{ $award['title'] }}</span>
                            <span class="fx-tabular text-xs font-extrabold {{ $badgeClasses }} shrink-0">{{ $award['stat'] }}</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="w-2.5 h-2.5 rounded-full shrink-0" style="background-color: {{ $award['color'] }}"></span>
                            <span class="text-base font-extrabold text-white truncate">{{ $award['winner'] }}</span>
                        </div>
                        <p class="text-xs text-slate-300 leading-snug">{{ $award['detail'] }}</p>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    <!-- Detailed Per-Player Stats Table -->
    @if(!empty($stats['players']))
        <section class="fx-card p-5 space-y-3">
            <p class="fx-kicker">Player Breakdown</p>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="border-b border-white/10 fx-tabular text-[10px] uppercase tracking-wider text-slate-400">
                            <th class="py-2 pr-3">Player</th>
                            <th class="py-2 px-2">Score</th>
                            <th class="py-2 px-2">Top {{ $game->top_answers_count }}</th>
                            <th class="py-2 px-2">Avg Rank</th>
                            <th class="py-2 px-2">#{{ $game->top_answers_count }}s</th>
                            <th class="py-2 px-2">Friction</th>
                            <th class="py-2 px-2">Just Over (#{{ $game->top_answers_count + 1 }}–#{{ $game->top_answers_count + 2 }})</th>
                            <th class="py-2 pl-2">Off / Time</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/[0.06]">
                        @foreach($stats['players'] as $row)
                            <tr>
                                <td class="py-2.5 pr-3 font-semibold text-white">
                                    <span class="inline-flex items-center gap-2">
                                        <span class="w-2 h-2 rounded-full shrink-0" style="background-color: {{ $row['color'] }}"></span>
                                        {{ $row['name'] }}
                                    </span>
                                </td>
                                <td class="py-2.5 px-2 fx-tabular font-extrabold {{ $row['score'] >= 0 ? 'text-safe' : 'text-friction' }}">
                                    {{ $row['score'] > 0 ? '+' : '' }}{{ $row['score'] }}
                                </td>
                                <td class="py-2.5 px-2 fx-tabular text-slate-200">{{ $row['top10_hits'] }}/{{ $row['rounds_played'] }} ({{ $row['hit_rate'] }}%)</td>
                                <td class="py-2.5 px-2 fx-tabular text-slate-300">{{ $row['avg_rank'] !== null ? '#' . $row['avg_rank'] : '—' }}</td>
                                <td class="py-2.5 px-2 fx-tabular font-bold {{ $row['bullseyes'] > 0 ? 'text-gold' : 'text-slate-500' }}">{{ $row['bullseyes'] }}</td>
                                <td class="py-2.5 px-2 fx-tabular font-bold {{ $row['friction_hits'] > 0 ? 'text-friction' : 'text-slate-500' }}">
                                    @if($row['friction_hits'] > 0)
                                        {{ $row['friction_hits'] }} <span class="font-normal text-slate-400">({{ implode(', ', array_map(fn ($r) => '#' . $r, $row['friction_ranks'])) }})</span>
                                    @else
                                        0
                                    @endif
                                </td>
                                <td class="py-2.5 px-2 fx-tabular font-bold {{ $row['near_miss_friction'] > 0 ? 'text-friction' : 'text-slate-500' }}">
                                    {{ $row['near_miss_friction'] }}
                                </td>
                                <td class="py-2.5 pl-2 fx-tabular text-slate-400">{{ $row['off_list'] + $row['no_answer'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</div>
