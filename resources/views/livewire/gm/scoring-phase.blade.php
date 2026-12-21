<?php

use App\Models\Game;
use App\Models\Round;
use App\Models\Player;
use App\Models\PlayerAnswer;
use App\Services\GameStateMachine;
use Livewire\Volt\Component;

new class extends Component {
    public Game $game;
    public Round $currentRound;

    public function nextRound(): void
    {
        $this->dispatch('transition-to-next-round');
    }

    public function goBackToRevealing(): void
    {
        $this->dispatch('transition-to-revealing');
    }

    public function correctAnswer(string $playerId, string $answerId): void
    {
        $stateMachine = new GameStateMachine($this->game);
        $stateMachine->overridePlayerAnswerMatch(
            $playerId,
            $answerId !== '' ? $answerId : null
        );

        $this->dispatch('state-updated');
    }

    public function with(): array
    {
        $players = $this->game->players->filter(fn($p) => $p->isActive());
        $answers = $this->currentRound->category->answers->sortBy('position');
        
        $playerAnswerMap = [];
        foreach ($this->currentRound->playerAnswers as $pa) {
            $playerAnswerMap[$pa->player_id] = [
                'answer' => $pa->answer,
                'answer_text' => $pa->answer?->display_text ?? $pa->answer?->text ?? $pa->input_text,
                'points' => $pa->points_awarded,
                'was_doubled' => $pa->was_doubled,
            ];
        }

        $hasNextRound = $this->game->rounds()->where('round_number', '>', $this->game->current_round)->exists();

        return [
            'players' => $players,
            'answers' => $answers,
            'playerAnswerMap' => $playerAnswerMap,
            'hasNextRound' => $hasNextRound,
        ];
    }
}; ?>

<div class="space-y-4">
    <section class="fx-card p-5 space-y-5">
        <div class="flex items-center justify-between pb-3.5 border-b border-white/10">
            <div>
                <p class="fx-kicker">Round {{ $game->current_round }} Summary</p>
                <h2 class="fx-display text-2xl text-white mt-0.5">Round Complete</h2>
            </div>
            <span class="fx-badge bg-safe/10 text-safe border border-safe/35">Scores Tallied</span>
        </div>

        <div class="flex flex-wrap justify-center gap-3">
            @foreach($players->sortByDesc('total_score')->values() as $index => $player)
                @php $pa = $playerAnswerMap[$player->id] ?? null; @endphp
                <div class="fx-subcard p-3.5 min-w-[11rem] flex-1 max-w-[15rem] {{ $index === 0 ? 'border-gold/50' : '' }}">
                    <div class="flex items-center justify-between gap-2 mb-1">
                        <div class="flex items-center gap-2 min-w-0">
                            <span class="w-2.5 h-2.5 rounded-full shrink-0" style="background-color: {{ $player->color }}"></span>
                            <span class="text-sm font-semibold text-white truncate">{{ $player->name }}</span>
                        </div>
                        <span class="fx-tabular text-[10px] font-bold text-slate-500">#{{ $index + 1 }}</span>
                    </div>
                    <div class="fx-tabular text-2xl font-extrabold text-white">{{ $player->total_score }}</div>
                    @if($pa)
                        <div class="mt-2 pt-2 border-t border-white/[0.06] text-xs">
                            <div class="text-slate-400 truncate">{{ $pa['answer_text'] }}</div>
                            <div class="fx-tabular font-bold mt-0.5 {{ $pa['points'] >= 0 ? 'text-safe' : 'text-friction' }}">
                                {{ $pa['points'] > 0 ? '+' : '' }}{{ $pa['points'] }} pts @if($pa['was_doubled']) (2×) @endif
                            </div>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>

        <div class="pt-3.5 border-t border-white/10 flex flex-wrap justify-between items-center gap-3">
            <button wire:click="goBackToRevealing" class="fx-btn fx-btn-subtle">
                &larr; Back to Reveal
            </button>
            <button wire:click="nextRound" class="fx-btn fx-btn-safe !px-5 !py-2.5">
                @if(!$hasNextRound && $game->current_round >= $game->total_rounds)
                    Finish Game &rarr;
                @else
                    Next Round &rarr;
                @endif
            </button>
        </div>
    </section>

    <!-- Review & Corrections -->
    <section class="fx-card p-5 space-y-3">
        <p class="fx-kicker">Review &amp; Override Submissions</p>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2.5">
            @foreach($players as $player)
                @php $pa = $playerAnswerMap[$player->id] ?? null; @endphp
                <div class="fx-subcard p-3" x-data="{ editing: false }">
                    <div class="flex items-center gap-2 mb-1.5">
                        <span class="w-2 h-2 rounded-full" style="background-color: {{ $player->color }}"></span>
                        <span class="text-xs font-semibold text-white">{{ $player->name }}</span>
                    </div>

                    @if($pa)
                        <div x-show="!editing">
                            <div class="text-xs text-slate-300 truncate mb-2">{{ $pa['answer_text'] }}</div>
                            <div class="flex items-center justify-between">
                                <span class="fx-tabular text-[11px] font-bold {{ $pa['points'] >= 0 ? 'text-safe' : 'text-friction' }}">
                                    {{ $pa['points'] > 0 ? '+' : '' }}{{ $pa['points'] }} @if($pa['was_doubled']) (2×) @endif
                                </span>
                                <button @click="editing = true" class="text-[11px] font-bold uppercase tracking-wider text-signal hover:text-white cursor-pointer">Correct</button>
                            </div>
                        </div>
                        <div x-show="editing" x-cloak class="space-y-1.5">
                            @php
                                $scoringSelectOptions = array_merge(
                                    [['value' => '', 'label' => 'Off List (' . $game->not_on_list_penalty . ' pts)', 'tone' => 'default']],
                                    $answers->map(fn($a) => [
                                        'value' => $a->id,
                                        'label' => '#' . $a->position . ' ' . $a->display_text,
                                        'tone' => $a->is_friction ? 'friction' : 'safe',
                                    ])->values()->all()
                                );
                            @endphp
                            <x-fx-select
                                :options="$scoringSelectOptions"
                                :value="$pa['answer']?->id"
                                :placeholder="'Off List (' . $game->not_on_list_penalty . ' pts)'"
                                :compact="true"
                                :min-menu-width="240"
                                trigger-class="bg-canvas border border-white/15 text-slate-200"
                                on-select="$wire.correctAnswer('{{ $player->id }}', value); editing = false"
                            />
                            <button @click="editing = false" class="text-[10px] font-bold uppercase text-slate-500 hover:text-white cursor-pointer">Cancel</button>
                        </div>
                    @else
                        <div class="text-xs text-slate-500 italic">No answer submitted</div>
                    @endif
                </div>
            @endforeach
        </div>
    </section>
</div>
