<?php

use App\Models\Game;
use App\Models\Round;
use App\Models\Player;
use App\Models\RoundDouble;
use App\Services\GameStateMachine;
use Livewire\Attributes\On;
use Livewire\Volt\Component;

new class extends Component {
    public Game $game;
    public Round $currentRound;

    public array $playerAnswers = [];
    public array $playerDoubles = [];

    public function mount(): void
    {
        $this->loadPlayerState();
    }

    #[On('echo:game.{game.id},.player.answer.submitted')]
    #[On('echo:game.{game.id},.state.updated')]
    #[On('gm-sync-answers')]
    #[On('player-answer-updated')]
    public function syncSubmittedAnswers(): void
    {
        $stateMachine = new GameStateMachine($this->game);
        if ($stateMachine->checkAndHandleTimeout()) {
            $this->game->refresh();
            $this->currentRound->refresh();
            $this->loadPlayerState();
            $this->dispatch('player-answer-updated');
            return;
        }

        $this->loadPlayerState(onlyMissing: true);
    }

    public function loadPlayerState(bool $onlyMissing = false): void
    {
        $this->currentRound->load(['playerAnswers.player', 'playerAnswers.answer', 'category.answers']);
        $introDoubleIds = RoundDouble::where('round_id', $this->currentRound->id)
            ->pluck('player_id')
            ->all();

        foreach ($this->game->players->filter(fn($p) => $p->isActive()) as $player) {
            $existing = $this->currentRound->playerAnswers->where('player_id', $player->id)->first();
            if ($existing) {
                // Always keep raw input_text so canonical list wording never leaks to TV or phones
                if (!$onlyMissing || empty($this->playerAnswers[$player->id])) {
                    $this->playerAnswers[$player->id] = $existing->input_text ?? '';
                }
                $this->playerDoubles[$player->id] = (bool) $existing->was_doubled;
            } else {
                if (!$onlyMissing || !array_key_exists($player->id, $this->playerAnswers)) {
                    $this->playerAnswers[$player->id] = '';
                }
                $this->playerDoubles[$player->id] = in_array($player->id, $introDoubleIds, true);
            }
        }
    }

    public function submitPlayerAnswer(string $playerId): void
    {
        $answerText = trim($this->playerAnswers[$playerId] ?? '');
        if (empty($answerText)) return;

        // 2x Double is strictly locked in during Intro before Answer Collection begins
        $stateMachine = new GameStateMachine($this->game);
        $stateMachine->submitPlayerAnswer(
            $playerId,
            $answerText,
            null
        );

        $this->loadPlayerState();
        $this->dispatch('player-answer-updated');
    }

    public function overrideAnswerMatch(string $playerId, string $answerId): void
    {
        $stateMachine = new GameStateMachine($this->game);
        $stateMachine->overridePlayerAnswerMatch(
            $playerId,
            $answerId !== '' ? $answerId : null
        );

        $this->loadPlayerState();
        $this->dispatch('player-answer-updated');
    }

    public function startRevealing(): void
    {
        if (!$this->allAnswersCollected()) return;
        $this->dispatch('transition-to-reveal');
    }

    public function goBackToIntro(): void
    {
        $this->dispatch('transition-to-intro');
    }

    public function allAnswersCollected(): bool
    {
        $this->currentRound->load('playerAnswers');
        $activePlayers = $this->game->players->filter(fn($p) => $p->isActive());
        foreach ($activePlayers as $player) {
            $hasAnswer = $this->currentRound->playerAnswers->where('player_id', $player->id)->isNotEmpty();
            if (!$hasAnswer && empty($this->playerAnswers[$player->id] ?? '')) {
                return false;
            }
        }
        return true;
    }

    public function confirmRemovePlayer(string $playerId): void
    {
        $this->dispatch('confirm-remove-player', playerId: $playerId);
    }

    public function with(): array
    {
        $this->currentRound->load(['playerAnswers.player', 'playerAnswers.answer', 'category.answers']);
        $answers = $this->currentRound->category->answers->sortBy('position');

        $matcher = new \App\Services\AnswerMatcher();
        $playerAnswerMap = [];
        foreach ($this->currentRound->playerAnswers as $pa) {
            $isUnanswered = $pa->input_text === null || trim((string) $pa->input_text) === '' || $pa->input_text === 'Timed Out';
            if (empty($this->playerAnswers[$pa->player_id]) && !$isUnanswered) {
                $this->playerAnswers[$pa->player_id] = $pa->input_text ?? '';
            }
            $suggestions = (!$isUnanswered && $pa->answer_id === null)
                ? $matcher->suggestTop((string) $pa->input_text, $answers, 2)
                : [];
            $playerAnswerMap[$pa->player_id] = [
                'raw_text' => $isUnanswered ? '' : (string) $pa->input_text,
                'is_unanswered' => $isUnanswered,
                'answer_id' => $pa->answer_id,
                'answer' => $pa->answer,
                'is_on_list' => $pa->answer_id !== null,
                'is_friction' => (bool) ($pa->answer?->is_friction ?? false),
                'points' => $pa->points_awarded,
                'was_doubled' => (bool) $pa->was_doubled,
                'suggestions' => $suggestions,
            ];
        }

        $turnOrder = collect($this->game->getTurnOrderForRound($this->game->current_round))
            ->filter(fn($p) => $p->isActive());

        $stateMachine = new GameStateMachine($this->game);
        $turnInfo = $stateMachine->getCurrentTurnInfo();

        $secondsLeft = null;
        if (
            $turnInfo['timerMode'] === 'countdown'
            && $this->game->timer_running
            && $this->game->timer_started_at
            && $turnInfo['turnDuration'] > 0
        ) {
            $elapsed = max(0, now()->timestamp - $this->game->timer_started_at->timestamp);
            $secondsLeft = max(0, $turnInfo['turnDuration'] - $elapsed);
        }

        return [
            'turnOrder' => $turnOrder,
            'playerAnswerMap' => $playerAnswerMap,
            'answerOptions' => $answers,
            'currentPlayer' => $turnInfo['currentPlayer'],
            'timerMode' => $turnInfo['timerMode'],
            'secondsLeft' => $secondsLeft,
            'isBlindMode' => $this->game->isBlindMode(),
            'isTeamMode' => $this->game->isTeamMode(),
            'allAnswered' => $turnInfo['allAnswered'],
        ];
    }
}; ?>

<div class="fx-card p-4 sm:p-5 space-y-4" wire:poll.1s="syncSubmittedAnswers">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3.5 border-b border-white/10">
        <div>
            <div class="flex items-center gap-2 mb-1">
                <span class="fx-badge bg-signal/10 text-signal border border-signal/35">● Collecting</span>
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

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            @if($isBlindMode)
                <span class="fx-badge bg-gold/10 text-gold border border-gold/35">
                    @if($allAnswered)
                        Blind · All In
                    @elseif($secondsLeft !== null)
                        Blind Round · {{ $secondsLeft }}s
                    @else
                        Blind · Simultaneous
                    @endif
                </span>
            @elseif($currentPlayer)
                <span class="fx-badge bg-gold/10 text-gold border border-gold/35">
                    Turn: {{ $currentPlayer->name }}@if($secondsLeft !== null) · {{ $secondsLeft }}s @endif
                </span>
            @endif
            @if($isTeamMode)
                <span class="fx-badge bg-signal/10 text-signal border border-signal/35">Team Mode</span>
            @endif
            <span class="fx-badge bg-surface-elev text-slate-300 border border-white/10">
                {{ $currentRound->playerAnswers->count() }}/{{ $turnOrder->count() }} In
            </span>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3">
        @foreach($turnOrder as $player)
            @php
                $existingAnswer = $playerAnswerMap[$player->id] ?? null;
                $isCurrent = !$isBlindMode && $currentPlayer && $player->id === $currentPlayer->id;
                $isDisconnected = !$isTeamMode && $player->isGmControlled() && !$player->isGmCreated();
            @endphp
            <div class="fx-subcard p-3 transition {{ $isCurrent ? 'border-signal/60 bg-signal/[0.06]' : ($existingAnswer ? 'border-white/15' : '') }}">
                <div class="flex items-center justify-between gap-2 mb-2">
                    <div class="flex items-center gap-2 min-w-0">
                        <span class="w-2.5 h-2.5 rounded-full shrink-0" style="background-color: {{ $player->color }}"></span>
                        <span class="font-semibold text-sm text-white truncate">{{ $player->name }}</span>
                        @if($isDisconnected)
                            <span class="fx-badge !text-[9px] !py-0 !px-1.5 bg-gold/10 text-gold border border-gold/30">DC</span>
                        @endif
                    </div>
                    @if($existingAnswer)
                        @if($existingAnswer['is_on_list'])
                            <span class="fx-tabular text-[10px] font-bold uppercase {{ $existingAnswer['is_friction'] ? 'text-friction' : 'text-safe' }}">
                                #{{ $existingAnswer['answer']->position }} · {{ $existingAnswer['points'] > 0 ? '+' : '' }}{{ $existingAnswer['points'] }}@if($existingAnswer['was_doubled']) (2×)@endif
                            </span>
                        @elseif($existingAnswer['is_unanswered'])
                            <span class="fx-tabular text-[10px] font-bold uppercase text-friction">
                                No Answer Provided · {{ $existingAnswer['points'] }}@if($existingAnswer['was_doubled']) (2×)@endif
                            </span>
                        @else
                            <span class="fx-tabular text-[10px] font-bold uppercase text-slate-400">
                                Off List · {{ $existingAnswer['points'] }}@if($existingAnswer['was_doubled']) (2×)@endif
                            </span>
                        @endif
                    @elseif($isCurrent)
                        <span class="fx-tabular text-[10px] font-bold uppercase text-signal">Active</span>
                    @endif
                </div>

                <!-- Raw Player Entry (shown as-is on TV and player phone) -->
                <div class="flex items-center gap-1.5">
                    <div class="relative flex-1 min-w-0">
                        <input type="text"
                               wire:model="playerAnswers.{{ $player->id }}"
                               @keydown.enter="$wire.submitPlayerAnswer('{{ $player->id }}')"
                               placeholder="{{ ($existingAnswer['is_unanswered'] ?? false) ? 'No answer provided...' : 'Raw answer...' }}"
                               class="fx-input !py-1.5 !px-2.5 text-sm">
                    </div>

                    @if($playerDoubles[$player->id] ?? false)
                        <span title="{{ $game->double_multiplier }}× Double locked in during Intro"
                              class="h-8 px-2 rounded-md fx-tabular text-xs font-extrabold border border-gold bg-gold text-canvas inline-flex items-center shrink-0">
                            {{ $game->double_multiplier }}×
                        </span>
                    @endif

                    <button type="button"
                            wire:click="submitPlayerAnswer('{{ $player->id }}')"
                            class="fx-btn fx-btn-ghost !py-1.5 !px-2.5 h-8">
                        Set
                    </button>
                </div>

                <!-- Private GM Match Override (does not alter raw text shown on TV/phones) -->
                @if($existingAnswer)
                    @if(!empty($existingAnswer['suggestions']))
                        <div class="mt-2 flex flex-wrap items-center gap-1.5">
                            <span class="fx-tabular text-[9px] font-bold uppercase tracking-wider text-gold">Possible:</span>
                            @foreach($existingAnswer['suggestions'] as $sug)
                                <button type="button"
                                        wire:click="overrideAnswerMatch('{{ $player->id }}', '{{ $sug['answer']->id }}')"
                                        class="px-2 py-0.5 rounded text-[10px] font-bold bg-gold/15 text-gold border border-gold/40 hover:bg-gold hover:text-canvas transition cursor-pointer truncate max-w-full"
                                        title="Click to match #{{ $sug['answer']->position }} {{ $sug['answer']->display_text }}">
                                    #{{ $sug['answer']->position }} {{ \Illuminate\Support\Str::limit($sug['answer']->display_text, 24) }} ✓
                                </button>
                            @endforeach
                        </div>
                    @endif
                    <div class="mt-2 pt-2 border-t border-white/[0.08] flex items-center gap-2">
                        <span class="fx-kicker !text-[9px] shrink-0">Match</span>
                        @php
                            $matchSelectOptions = array_merge(
                                [['value' => '', 'label' => 'Off List (' . $game->not_on_list_penalty . ' pts)', 'tone' => 'default']],
                                $answerOptions->map(fn($a) => [
                                    'value' => $a->id,
                                    'label' => '#' . $a->position . ' ' . $a->display_text . ' (' . ($a->points > 0 ? '+' : '') . $a->points . ($a->is_friction ? ' · Friction' : '') . ')',
                                    'tone' => $a->is_friction ? 'friction' : 'safe',
                                ])->values()->all()
                            );
                        @endphp
                        <div class="flex-1 min-w-0">
                            <x-fx-select
                                :options="$matchSelectOptions"
                                :value="$existingAnswer['answer_id']"
                                :placeholder="'Off List (' . $game->not_on_list_penalty . ' pts)'"
                                :compact="true"
                                :min-menu-width="260"
                                trigger-class="bg-canvas border {{ $existingAnswer['is_on_list'] ? ($existingAnswer['is_friction'] ? 'border-friction/45 text-friction' : 'border-safe/40 text-safe') : 'border-white/15 text-slate-300' }}"
                                on-select="$wire.overrideAnswerMatch('{{ $player->id }}', value)"
                            />
                        </div>
                    </div>
                @endif
            </div>
        @endforeach
    </div>

    <div class="pt-3.5 border-t border-white/10 flex flex-wrap justify-between items-center gap-3">
        <button wire:click="goBackToIntro" class="fx-btn fx-btn-subtle">
            &larr; Back to Intro
        </button>

        <button wire:click="startRevealing"
                @disabled(!$this->allAnswersCollected())
                class="fx-btn fx-btn-danger !px-5 !py-2.5">
            Start Reveal &rarr;
        </button>
    </div>
</div>
