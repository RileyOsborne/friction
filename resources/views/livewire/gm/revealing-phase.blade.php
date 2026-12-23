<?php

use App\Models\Game;
use App\Models\Round;
use App\Services\GameStateMachine;
use Livewire\Volt\Component;

new class extends Component {
    public Game $game;
    public Round $currentRound;
    public int $revealedCount = 0;

    public function mount(): void
    {
        $this->revealedCount = $this->currentRound->current_slide;
    }

    public function revealNext(): void
    {
        $stateMachine = new GameStateMachine($this->game);
        $this->revealedCount = $stateMachine->revealNext();
        $this->currentRound->refresh();
        $this->dispatch('state-updated');
    }

    public function revealAll(): void
    {
        $stateMachine = new GameStateMachine($this->game);
        $stateMachine->revealAll();
        $this->currentRound->refresh();
        $this->revealedCount = $this->currentRound->current_slide;
        $this->dispatch('state-updated');
    }

    public function showScores(): void
    {
        $this->dispatch('transition-to-scoring');
    }

    public function goBackToCollecting(): void
    {
        $this->dispatch('transition-to-collecting');
    }

    public function overrideAnswerMatch(string $playerId, string $answerId): void
    {
        $stateMachine = new GameStateMachine($this->game);
        $stateMachine->overridePlayerAnswerMatch(
            $playerId,
            $answerId !== '' ? $answerId : null
        );
        $stateMachine->broadcast();

        $this->currentRound->refresh();
        $this->currentRound->load(['playerAnswers.player', 'playerAnswers.answer']);
        $this->dispatch('state-updated');
    }

    public function with(): array
    {
        $this->currentRound->load(['playerAnswers.player', 'playerAnswers.answer', 'category.answers']);
        $answers = $this->currentRound->category->answers->sortBy('position');

        $matcher = new \App\Services\AnswerMatcher();
        $playerAnswerMap = [];
        foreach ($this->currentRound->playerAnswers as $pa) {
            $isUnanswered = $pa->input_text === null || trim((string) $pa->input_text) === '' || $pa->input_text === 'Timed Out';
            $suggestions = (!$isUnanswered && $pa->answer_id === null)
                ? $matcher->suggestTop((string) $pa->input_text, $answers, 2)
                : [];
            $playerAnswerMap[$pa->player_id] = [
                'answer' => $pa->answer,
                'answer_id' => $pa->answer_id,
                'raw_text' => $isUnanswered ? '' : (string) $pa->input_text,
                'is_unanswered' => $isUnanswered,
                'points' => $pa->points_awarded,
                'was_doubled' => (bool) $pa->was_doubled,
                'suggestions' => $suggestions,
            ];
        }

        $activePlayers = $this->game->players
            ->filter(fn ($p) => $p->isActive())
            ->sortBy('position')
            ->values();

        return [
            'answers' => $answers,
            'playerAnswerMap' => $playerAnswerMap,
            'activePlayers' => $activePlayers,
            'players' => $this->game->players,
        ];
    }
}; ?>

<div class="fx-card p-4 sm:p-5 space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3 pb-3.5 border-b border-white/10">
        <div>
            <div class="flex items-center gap-2 mb-1">
                <span class="fx-badge bg-friction/15 text-friction border border-friction/35">● Board Reveal</span>
                <span class="fx-kicker">Round {{ $game->current_round }}</span>
            </div>
            <h2 class="fx-display text-2xl text-white leading-tight">{{ $currentRound->category->title }}</h2>
            @if($currentRound->category->attribution || $currentRound->category->description)
                <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1 mt-1">
                    @if($currentRound->category->attribution)
                        <span class="fx-tabular text-xs font-semibold text-signal">{{ $currentRound->category->attribution }}</span>
                    @endif
                    @if($currentRound->category->description)
                        <span class="text-xs text-slate-300">{{ $currentRound->category->description }}</span>
                    @endif
                </div>
            @endif
        </div>

        <span class="fx-badge bg-surface-elev text-signal border border-white/10">
            {{ $revealedCount }}/{{ $answers->count() }} Revealed
        </span>
    </div>

    <!-- Matte 3-column reveal board (neutral Top 10 cards so player chips never clash) -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
        @foreach($answers as $answer)
            @php
                $isRevealed = $answer->position <= $revealedCount;
                $isLatest = $answer->position === $revealedCount;
                $isFriction = $answer->position > $game->top_answers_count;
                $playersWithThis = collect($playerAnswerMap)->filter(fn($pa) => ($pa['answer']?->id ?? null) === $answer->id);
            @endphp
            <div class="relative overflow-hidden rounded-md px-3 py-2 border transition flex items-center justify-between gap-2
                {{ $isRevealed
                    ? ($isFriction
                        ? ($isLatest ? 'bg-[#2a1219] border-friction/85' : 'bg-[#2a1219] border-friction/60')
                        : ($isLatest ? 'bg-surface-elev border-white/35' : 'bg-surface-elev border-white/20'))
                    : ($isFriction ? 'fx-friction-unrevealed' : 'fx-card-back') }}">
                <div class="flex items-center gap-2.5 min-w-0">
                    <span class="fx-tabular text-[11px] font-extrabold px-1.5 py-0.5 rounded shrink-0
                        {{ $isRevealed
                            ? ($isFriction ? 'bg-friction text-white' : 'bg-white text-canvas')
                            : ($isFriction ? 'border border-friction/60 text-friction' : 'border border-white/25 text-slate-300') }}">
                        #{{ $answer->position }}
                    </span>
                    <div class="min-w-0">
                        <div class="text-sm font-semibold {{ $isRevealed ? 'text-white' : 'text-slate-400' }} truncate">
                            {{ $isRevealed ? $answer->text : 'Unrevealed' }}
                        </div>
                        @if($isRevealed && $playersWithThis->count() > 0)
                            <div class="flex flex-wrap gap-1 mt-1">
                                @foreach($playersWithThis as $playerId => $pa)
                                    @php $pl = $players->find($playerId); @endphp
                                    @if($pl)
                                        <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide"
                                              style="background-color: {{ $pl->color }}; color: {{ getContrastColor($pl->color) }};">
                                            {{ $pl->name }}@if($pa['was_doubled']) · 2×@endif
                                        </span>
                                    @endif
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
                <div class="text-right shrink-0">
                    <div class="fx-tabular text-sm font-bold {{ $isFriction ? 'text-friction' : 'text-safe' }}">
                        {{ $answer->points > 0 ? '+' : '' }}{{ $answer->points }}
                    </div>
                    @if($isRevealed && $answer->stat)
                        <div class="fx-tabular text-[10px] text-slate-500">{{ $answer->stat }}</div>
                    @endif
                </div>
            </div>
        @endforeach
    </div>

    <!-- Inline GM Answer Match Adjustments (live-updates board & TV immediately) -->
    @if(!empty($playerAnswerMap))
        @php
            $matchSelectOptions = array_merge(
                [['value' => '', 'label' => 'Off List (' . $game->not_on_list_penalty . ' pts)', 'tone' => 'default']],
                $answers->map(fn ($a) => [
                    'value' => $a->id,
                    'label' => '#' . $a->position . ' ' . $a->display_text . ' (' . ($a->points > 0 ? '+' : '') . $a->points . ($a->is_friction ? ' · Friction' : '') . ')',
                    'tone' => $a->is_friction ? 'friction' : 'safe',
                ])->values()->all()
            );
        @endphp
        <div class="pt-3 border-t border-white/10 space-y-2.5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="fx-kicker">Submitted Answers &amp; Match Override</span>
                <span class="text-[11px] text-slate-400">Adjust any match live — updates the reveal board &amp; scores immediately</span>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-2.5">
                @foreach($activePlayers as $pl)
                    @php $pa = $playerAnswerMap[$pl->id] ?? null; @endphp
                    @if($pa)
                        @php
                            $isOnList = $pa['answer_id'] !== null;
                            $isFrictionHit = (bool) ($pa['answer']?->is_friction ?? false);
                        @endphp
                        <div wire:key="reveal-override-{{ $pl->id }}" class="fx-subcard p-2.5 space-y-2">
                            <div class="flex items-center justify-between gap-2">
                                <div class="flex items-center gap-2 min-w-0">
                                    <span class="w-2.5 h-2.5 rounded-full shrink-0" style="background-color: {{ $pl->color }}"></span>
                                    <span class="text-xs font-bold text-white truncate">{{ $pl->name }}</span>
                                    @if($pa['was_doubled'])
                                        <span class="fx-badge !text-[9px] !py-0 !px-1.5 bg-gold text-canvas">{{ $game->double_multiplier }}×</span>
                                    @endif
                                </div>
                                <span class="fx-tabular text-[11px] font-bold shrink-0 {{ $isOnList ? ($isFrictionHit ? 'text-friction' : 'text-safe') : 'text-slate-400' }}">
                                    {{ $pa['points'] > 0 ? '+' : '' }}{{ $pa['points'] }} pts
                                </span>
                            </div>
                            <div class="text-xs text-slate-300 truncate" title="{{ $pa['is_unanswered'] ? 'No Answer Provided' : $pa['raw_text'] }}">
                                @if($pa['is_unanswered'])
                                    <span class="italic text-slate-400">No Answer Provided</span>
                                @else
                                    &ldquo;{{ $pa['raw_text'] }}&rdquo;
                                @endif
                            </div>
                            @if(!empty($pa['suggestions']))
                                <div class="flex flex-wrap items-center gap-1">
                                    <span class="fx-tabular text-[9px] font-bold uppercase text-gold">Possible:</span>
                                    @foreach($pa['suggestions'] as $sug)
                                        <button type="button"
                                                wire:click="overrideAnswerMatch('{{ $pl->id }}', '{{ $sug['answer']->id }}')"
                                                class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-gold/15 text-gold border border-gold/40 hover:bg-gold hover:text-canvas transition cursor-pointer truncate max-w-full">
                                            #{{ $sug['answer']->position }} {{ \Illuminate\Support\Str::limit($sug['answer']->display_text, 22) }} ✓
                                        </button>
                                    @endforeach
                                </div>
                            @endif
                            <x-fx-select
                                :options="$matchSelectOptions"
                                :value="$pa['answer_id']"
                                :placeholder="'Off List (' . $game->not_on_list_penalty . ' pts)'"
                                :compact="true"
                                :min-menu-width="260"
                                trigger-class="bg-canvas border {{ $isOnList ? ($isFrictionHit ? 'border-friction/45 text-friction' : 'border-safe/40 text-safe') : 'border-white/15 text-slate-300' }}"
                                on-select="$wire.overrideAnswerMatch('{{ $pl->id }}', value)"
                            />
                        </div>
                    @endif
                @endforeach
            </div>
        </div>
    @endif

    <div class="pt-3.5 border-t border-white/10 flex flex-wrap justify-between items-center gap-3">
        <div class="flex items-center gap-2">
            <button wire:click="goBackToCollecting" class="fx-btn fx-btn-subtle">
                &larr; Back to Inputs
            </button>
            <button wire:click="revealAll" class="fx-btn fx-btn-ghost">
                Reveal All
            </button>
        </div>

        <div>
            @if($revealedCount < $answers->count())
                <button wire:click="revealNext" class="fx-btn fx-btn-primary !px-5 !py-2.5">
                    Reveal #{{ $revealedCount + 1 }} &rarr;
                </button>
            @else
                <button wire:click="showScores" class="fx-btn fx-btn-safe !px-5 !py-2.5">
                    Show Scores &rarr;
                </button>
            @endif
        </div>
    </div>
</div>
