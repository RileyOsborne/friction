<?php

use App\Models\Game;
use App\Models\Round;
use App\Models\Player;
use App\Services\GameStateMachine;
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

    public function loadPlayerState(): void
    {
        $this->currentRound->load(['playerAnswers.player', 'category.answers']);
        
        foreach ($this->game->players->filter(fn($p) => $p->isActive()) as $player) {
            $existing = $this->currentRound->playerAnswers->where('player_id', $player->id)->first();
            if ($existing) {
                $this->playerAnswers[$player->id] = $existing->answer?->display_text 
                    ?? $existing->answer?->text 
                    ?? $existing->input_text;
            } else {
                $this->playerAnswers[$player->id] = '';
            }
            $this->playerDoubles[$player->id] = $existing?->was_doubled ?? false;
        }
    }

    public function submitPlayerAnswer(string $playerId): void
    {
        $answerText = trim($this->playerAnswers[$playerId] ?? '');
        if (empty($answerText)) return;

        $stateMachine = new GameStateMachine($this->game);
        $stateMachine->submitPlayerAnswer(
            $playerId,
            $answerText,
            $this->playerDoubles[$playerId] ?? false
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
        $answers = $this->currentRound->category->answers->sortBy('position');
        
        $playerAnswerMap = [];
        foreach ($this->currentRound->playerAnswers as $pa) {
            $playerAnswerMap[$pa->player_id] = [
                'answer_text' => $pa->answer?->display_text ?? $pa->answer?->text ?? $pa->input_text,
                'is_on_list' => $pa->answer_id !== null,
            ];
        }

        $turnOrder = collect($this->game->getTurnOrderForRound($this->game->current_round))
            ->filter(fn($p) => $p->isActive());

        $stateMachine = new GameStateMachine($this->game);
        $turnInfo = $stateMachine->getCurrentTurnInfo();

        return [
            'turnOrder' => $turnOrder,
            'playerAnswerMap' => $playerAnswerMap,
            'answerOptions' => $answers,
            'currentPlayer' => $turnInfo['currentPlayer'],
            'timerMode' => $turnInfo['timerMode'],
        ];
    }
}; ?>

<div class="fx-card p-4 sm:p-5 space-y-4">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3.5 border-b border-white/10">
        <div>
            <div class="flex items-center gap-2 mb-1">
                <span class="fx-badge bg-signal/10 text-signal border border-signal/35">● Collecting</span>
                <span class="fx-kicker">Round {{ $game->current_round }}</span>
            </div>
            <h2 class="fx-display text-2xl text-white leading-tight">{{ $currentRound->category->title }}</h2>
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            @if($currentPlayer)
                <span class="fx-badge bg-gold/10 text-gold border border-gold/35">
                    Turn: {{ $currentPlayer->name }}
                </span>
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
                $isCurrent = $currentPlayer && $player->id === $currentPlayer->id;
                $isDisconnected = $player->isGmControlled() && !$player->isGmCreated();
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
                        <span class="fx-tabular text-[10px] font-bold uppercase {{ $existingAnswer['is_on_list'] ? 'text-safe' : 'text-friction' }}">
                            {{ $existingAnswer['is_on_list'] ? 'On List' : 'Off List' }}
                        </span>
                    @elseif($isCurrent)
                        <span class="fx-tabular text-[10px] font-bold uppercase text-signal">Active</span>
                    @endif
                </div>

                <div class="flex items-center gap-1.5" x-data="{ open: false }">
                    <div class="relative flex-1 min-w-0">
                        <input type="text"
                               wire:model="playerAnswers.{{ $player->id }}"
                               @focus="open = true"
                               @blur="setTimeout(() => open = false, 200)"
                               @keydown.enter="open = false; $wire.submitPlayerAnswer('{{ $player->id }}')"
                               placeholder="Enter answer..."
                               class="fx-input !py-1.5 !px-2.5 text-sm">

                        <!-- Autocomplete -->
                        <div x-show="open" x-cloak
                             class="absolute z-50 w-full mt-1 bg-surface border border-white/15 rounded-md shadow-xl max-h-48 overflow-auto custom-scrollbar"
                             x-data="{ input: '' }"
                             x-effect="input = ($wire.playerAnswers['{{ $player->id }}'] || '').toLowerCase()">
                            @foreach($answerOptions as $answer)
                                <button type="button"
                                        x-show="input.length > 0 && '{{ strtolower(addslashes($answer->display_text)) }}'.includes(input)"
                                        @click="$wire.set('playerAnswers.{{ $player->id }}', '{{ addslashes($answer->display_text) }}'); open = false; $wire.submitPlayerAnswer('{{ $player->id }}')"
                                        class="w-full text-left px-3 py-2 hover:bg-surface-elev transition border-b border-white/[0.06] last:border-0 flex justify-between items-center gap-2 cursor-pointer">
                                    <div class="flex items-center gap-2 min-w-0">
                                        <span class="fx-tabular text-[10px] font-bold text-slate-500">#{{ $answer->position }}</span>
                                        <span class="text-xs font-semibold text-white truncate">{{ $answer->display_text }}</span>
                                    </div>
                                    <span class="fx-tabular text-[10px] font-bold {{ $answer->is_friction ? 'text-friction' : 'text-safe' }} shrink-0">
                                        {{ $answer->points > 0 ? '+' : '' }}{{ $answer->points }}
                                    </span>
                                </button>
                            @endforeach
                        </div>
                    </div>

                    @if($player->canUseDouble())
                        <button type="button"
                                @click="$wire.set('playerDoubles.{{ $player->id }}', !$wire.playerDoubles['{{ $player->id }}'])"
                                class="h-8 px-2 rounded-md fx-tabular text-xs font-bold border transition cursor-pointer {{ $playerDoubles[$player->id] ? 'bg-gold border-gold text-canvas' : 'bg-canvas border-white/15 text-slate-400 hover:text-white' }}">
                            2×
                        </button>
                    @endif

                    <button type="button"
                            wire:click="submitPlayerAnswer('{{ $player->id }}')"
                            class="fx-btn fx-btn-ghost !py-1.5 !px-2.5 h-8">
                        Set
                    </button>
                </div>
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
