<?php

use App\Models\Game;
use App\Models\Player;
use App\Models\Category;
use App\Models\Topic;
use App\Models\Answer;
use App\Models\Round;
use App\Services\GameStateMachine;
use Livewire\Volt\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

new #[Layout('components.layouts.app')] #[Title('Game Setup')] class extends Component {
    public Game $game;
    protected ?GameStateMachine $stateMachine = null;

    public string $gameName = '';
    public string $newPlayerName = '';
    public string $newPlayerColor = '#3B82F6';

    public array $roundCategories = [];

    public int $topAnswersCount;
    public int $frictionPenalty;
    public int $notOnListPenalty;
    public int $roundsPerPlayer;
    public int $doubleMultiplier;
    public int $doublesPerPlayer;
    public int $maxAnswersPerCategory;

    public bool $showAdvanced = false;

    public ?string $topicFilter = null;
    public string $searchQuery = '';

    public bool $showCategoryModal = false;
    public string $categoryTitle = '';
    public string $categoryDescription = '';
    public ?string $categoryTopicId = null;
    public string $newTopicName = '';
    public array $categoryAnswers = [];
    public array $categoryAnswerStats = [];
    public string $bulkAnswers = '';

    public bool $showRandomizeModal = false;
    public bool $showResetModal = false;

    public function mount(Game $game): void
    {
        abort_unless($game->user_id === auth()->id(), 403);
        $this->game = $game->load(['players', 'rounds.category']);
        $this->gameName = $game->name;

        $this->topAnswersCount = $game->top_answers_count;
        $this->frictionPenalty = $game->friction_penalty;
        $this->notOnListPenalty = $game->not_on_list_penalty;
        $this->roundsPerPlayer = $game->rounds_per_player;
        $this->doubleMultiplier = $game->double_multiplier;
        $this->doublesPerPlayer = $game->doubles_per_player;
        $this->maxAnswersPerCategory = $game->max_answers_per_category;

        $this->fixPlayerPositions();

        foreach ($game->rounds as $round) {
            $this->roundCategories[$round->round_number] = $round->category_id;
        }

        $this->resetCategoryForm();
        $this->checkReady();
    }

    public function updatedGameName(): void
    {
        $this->game->update(['name' => $this->gameName]);
    }

    public function updated($property): void
    {
        if (in_array($property, [
            'topAnswersCount', 'frictionPenalty', 'notOnListPenalty', 
            'roundsPerPlayer', 'doubleMultiplier', 'doublesPerPlayer', 
            'maxAnswersPerCategory'
        ])) {
            $this->game->update([
                'top_answers_count' => $this->topAnswersCount,
                'friction_penalty' => $this->frictionPenalty,
                'not_on_list_penalty' => $this->notOnListPenalty,
                'rounds_per_player' => $this->roundsPerPlayer,
                'double_multiplier' => $this->doubleMultiplier,
                'doubles_per_player' => $this->doublesPerPlayer,
                'max_answers_per_category' => $this->maxAnswersPerCategory,
            ]);
            
            $this->game->recalculateFromPlayers();
            $this->game->refresh();
            $this->checkReady();
        }
    }

    private function fixPlayerPositions(): void
    {
        $playersNeedingPositions = $this->game->players()->where('position', 0)->get();
        if ($playersNeedingPositions->isEmpty()) return;

        $maxPosition = $this->game->players()->max('position') ?? 0;
        foreach ($playersNeedingPositions as $player) {
            $maxPosition++;
            $player->update(['position' => $maxPosition]);
        }
        $this->game->refresh();
    }

    public function with(): array
    {
        $user = auth()->user();
        $baseQuery = $user->categories()->with('topic')
            ->whereHas('answers', function ($q) {
                $q->where('position', '<=', 10);
            }, '>=', 10);

        $totalCategories = (clone $baseQuery)->count();

        $categories = (clone $baseQuery)
            ->when($this->topicFilter, fn($q) => $q->where('topic_id', $this->topicFilter))
            ->when($this->searchQuery, fn($q) => $q->where('title', 'like', "%{$this->searchQuery}%"))
            ->orderBy('title')
            ->get();

        $activePlayers = $this->game->players->filter(fn($p) => $p->isActive());
        $effectivePlayerCount = $activePlayers->count();
        $effectiveTotalRounds = $effectivePlayerCount * ($this->game->rounds_per_player ?? 2);

        return [
            'categories' => $categories,
            'totalCategories' => $totalCategories,
            'topics' => $user->topics()->orderBy('name')->get(),
            'effectivePlayerCount' => $effectivePlayerCount,
            'effectiveTotalRounds' => $effectiveTotalRounds,
            'activePlayers' => $activePlayers,
        ];
    }

    public function clearFilters(): void
    {
        $this->topicFilter = null;
        $this->searchQuery = '';
    }

    protected function getStateMachine(): GameStateMachine
    {
        if (!$this->stateMachine) {
            $this->stateMachine = new GameStateMachine($this->game);
        }
        return $this->stateMachine;
    }

    public function generateJoinCode(): void
    {
        if (!$this->game->join_code) {
            $this->game->update(['join_code' => Game::generateJoinCode()]);
            $this->game->refresh();
        }
        $this->broadcastLobbyState();
    }

    public function broadcastLobbyState(): void
    {
        $this->getStateMachine()->refresh();
        $state = $this->getStateMachine()->broadcast();
        $this->dispatch('game-state-updated', state: $state);
    }

    public function openCategoryModal(): void
    {
        $this->resetCategoryForm();
        $this->showCategoryModal = true;
    }

    public function closeCategoryModal(): void
    {
        $this->showCategoryModal = false;
    }

    public function resetCategoryForm(): void
    {
        $this->categoryTitle = '';
        $this->categoryDescription = '';
        $this->categoryTopicId = null;
        $this->newTopicName = '';
        $this->categoryAnswers = [];
        $this->categoryAnswerStats = [];
        $this->bulkAnswers = '';
        for ($i = 1; $i <= 15; $i++) {
            $this->categoryAnswers[$i] = '';
            $this->categoryAnswerStats[$i] = '';
        }
    }

    public function parseBulkAnswers(): void
    {
        $lines = array_filter(array_map('trim', explode("\n", $this->bulkAnswers)));
        $position = 1;

        foreach ($lines as $line) {
            if ($position > 15) break;
            $clean = preg_replace('/^[\d]+[\.\)\-]\s*/', '', $line);
            $clean = preg_replace('/^[\-\*\•]\s*/', '', $clean);

            if (preg_match('/^(.+)\s*[:]\s*([^:]+)$/', trim($clean), $matches)) {
                $this->categoryAnswers[$position] = trim($matches[1]);
                $this->categoryAnswerStats[$position] = trim($matches[2]);
            } else {
                $this->categoryAnswers[$position] = trim($clean);
                $this->categoryAnswerStats[$position] = '';
            }
            $position++;
        }
        $this->bulkAnswers = '';
    }

    public function saveCategory(): void
    {
        $this->validate([
            'categoryTitle' => 'required|string|max:255',
            'categoryAnswers.1' => 'required|string|max:255',
            'categoryAnswers.2' => 'required|string|max:255',
            'categoryAnswers.3' => 'required|string|max:255',
            'categoryAnswers.4' => 'required|string|max:255',
            'categoryAnswers.5' => 'required|string|max:255',
            'categoryAnswers.6' => 'required|string|max:255',
            'categoryAnswers.7' => 'required|string|max:255',
            'categoryAnswers.8' => 'required|string|max:255',
            'categoryAnswers.9' => 'required|string|max:255',
            'categoryAnswers.10' => 'required|string|max:255',
        ]);

        $topicId = $this->categoryTopicId;
        if ($this->categoryTopicId === '__new__' && !empty($this->newTopicName)) {
            $topic = auth()->user()->topics()->create(['name' => trim($this->newTopicName)]);
            $topicId = $topic->id;
        }

        $category = auth()->user()->categories()->create([
            'title' => $this->categoryTitle,
            'description' => $this->categoryDescription ?: null,
            'topic_id' => $topicId,
        ]);

        foreach ($this->categoryAnswers as $position => $text) {
            if (!empty(trim($text))) {
                Answer::create([
                    'category_id' => $category->id,
                    'text' => trim($text),
                    'stat' => trim($this->categoryAnswerStats[$position] ?? '') ?: null,
                    'position' => $position,
                ]);
            }
        }

        $this->showCategoryModal = false;
        $this->resetCategoryForm();
    }

    public function addPlayer(): void
    {
        $this->validate([
            'newPlayerName' => 'required|string|max:255',
            'newPlayerColor' => 'required|string',
        ]);

        $nextPosition = $this->game->players()->count() + 1;

        Player::create([
            'game_id' => $this->game->id,
            'name' => $this->newPlayerName,
            'color' => $this->newPlayerColor,
            'position' => $nextPosition,
        ]);

        $this->game->recalculateFromPlayers();
        $this->newPlayerName = '';
        $this->game->refresh();
        $this->checkReady();

        if ($this->game->join_code) {
            $this->broadcastLobbyState();
        }
    }

    public function removePlayer(Player $player): void
    {
        $player->delete();
        $this->game->refresh();
        $this->game->players()->orderBy('position')->get()->each(function ($p, $index) {
            $p->update(['position' => $index + 1]);
        });
        $this->game->recalculateFromPlayers();
        $this->game->refresh();
        $this->checkReady();

        if ($this->game->join_code) {
            $this->broadcastLobbyState();
        }
    }

    public function reorderPlayers(array $orderedIds): void
    {
        foreach ($orderedIds as $position => $playerId) {
            Player::where('id', $playerId)->update(['position' => $position + 1]);
        }
        $this->game->refresh();
    }

    public function setRoundCategory(int $roundNumber, ?string $categoryId): void
    {
        if ($categoryId === '__new__') {
            $this->openCategoryModal();
            return;
        }

        if (empty($categoryId)) {
            $this->game->rounds()->where('round_number', $roundNumber)->delete();
            unset($this->roundCategories[$roundNumber]);
        } else {
            Round::updateOrCreate(
                ['game_id' => $this->game->id, 'round_number' => $roundNumber],
                ['category_id' => $categoryId]
            );
            $this->roundCategories[$roundNumber] = $categoryId;
        }

        $this->game->refresh();
        $this->checkReady();
    }

    public function randomCategory(int $roundNumber): void
    {
        $usedCategoryIds = array_values($this->roundCategories);
        $currentSelection = $this->roundCategories[$roundNumber] ?? null;

        $available = auth()->user()->categories()->with('topic')
            ->whereHas('answers', function ($q) {
                $q->where('position', '<=', 10);
            }, '>=', 10)
            ->when($this->topicFilter, fn($q) => $q->where('topic_id', $this->topicFilter))
            ->when($this->searchQuery, fn($q) => $q->where('title', 'like', "%{$this->searchQuery}%"))
            ->whereNotIn('id', array_filter($usedCategoryIds, fn($id) => $id !== $currentSelection))
            ->inRandomOrder()
            ->first();

        if ($available) {
            $this->setRoundCategory($roundNumber, $available->id);
        }
    }

    public function tryRandomizeAll(): void
    {
        if (!empty(array_filter($this->roundCategories))) {
            $this->showRandomizeModal = true;
            return;
        }
        $this->randomizeAllCategories();
    }

    public function randomizeAllCategories(): void
    {
        $this->showRandomizeModal = false;
        $activePlayers = $this->game->players->filter(fn($p) => $p->isActive());
        $effectiveTotalRounds = $activePlayers->count() * ($this->game->rounds_per_player ?? 2);

        $available = auth()->user()->categories()->with('topic')
            ->whereHas('answers', function ($q) {
                $q->where('position', '<=', 10);
            }, '>=', 10)
            ->when($this->topicFilter, fn($q) => $q->where('topic_id', $this->topicFilter))
            ->when($this->searchQuery, fn($q) => $q->where('title', 'like', "%{$this->searchQuery}%"))
            ->inRandomOrder()
            ->limit($effectiveTotalRounds)
            ->get();

        $this->roundCategories = [];
        foreach ($available as $index => $category) {
            $roundNumber = $index + 1;
            Round::updateOrCreate(
                ['game_id' => $this->game->id, 'round_number' => $roundNumber],
                ['category_id' => $category->id]
            );
            $this->roundCategories[$roundNumber] = $category->id;
        }

        $this->game->rounds()->where('round_number', '>', $effectiveTotalRounds)->delete();
        $this->game->refresh();
        $this->checkReady();
    }

    public function refreshPlayerStatus(): void
    {
        $this->game->load('players');
        if ($this->game->join_code) {
            $this->broadcastLobbyState();
        }
        $this->checkReady();
    }

    public function checkReady(): void
    {
        $activePlayers = $this->game->players->filter(fn($p) => $p->isActive());
        $effectivePlayerCount = $activePlayers->count();
        $effectiveTotalRounds = $effectivePlayerCount * ($this->game->rounds_per_player ?? 2);

        if ($this->game->player_count !== $effectivePlayerCount) {
            $this->game->recalculateFromPlayers();
            $this->game->refresh();
        }

        $hasPlayers = $effectivePlayerCount > 0;
        $roundsReady = $this->game->rounds()->count() >= $effectiveTotalRounds;

        if ($hasPlayers && $roundsReady && $this->game->status === 'draft') {
            $this->game->update(['status' => 'ready']);
        } elseif ((!$hasPlayers || !$roundsReady) && $this->game->status === 'ready') {
            $this->game->update(['status' => 'draft']);
        }
    }

    public function startGame(): void
    {
        if ($this->game->status !== 'ready') return;

        if (!$this->game->join_code) {
            $this->game->update(['join_code' => Game::generateJoinCode()]);
        }

        $this->game->update(['current_round' => 1]);
        $this->game->refresh();
        $this->getStateMachine()->startGame();
        $this->redirect(route('games.control', $this->game), navigate: true);
    }

    public function resetGame(): void
    {
        $this->showResetModal = false;
        $this->game->players()->update(['total_score' => 0, 'double_used' => false]);
        foreach ($this->game->rounds as $round) {
            $round->playerAnswers()->delete();
        }
        $this->game->rounds()->update(['status' => 'pending', 'current_slide' => 0]);
        $this->game->update(['status' => 'ready', 'current_round' => 1]);
        $this->game->refresh();
        $this->dispatch('game-reset', gameId: $this->game->id);
    }
}; ?>

<div class="max-w-[1400px] mx-auto px-4 sm:px-6 lg:px-8 py-5 sm:py-6" wire:poll.3s="refreshPlayerStatus">
    @php
        $assignedRoundsCount = collect(range(1, max($effectiveTotalRounds, 1)))
            ->filter(fn($idx) => !empty($roundCategories[$idx]))
            ->count();
    @endphp

    <!-- Compact Page Header -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 pb-4 mb-5 border-b border-white/10">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2 mb-1.5">
                <a href="{{ route('games.index') }}" class="fx-kicker hover:text-white transition inline-flex items-center gap-1">
                    &larr; Games
                </a>
                <span class="text-slate-700">/</span>
                <span class="fx-badge border
                    @switch($game->status)
                        @case('draft') bg-surface-elev text-slate-400 border-white/10 @break
                        @case('ready') bg-signal/10 text-signal border-signal/35 @break
                        @case('playing') bg-safe/10 text-safe border-safe/35 @break
                        @case('completed') bg-slate-800 text-slate-300 border-white/15 @break
                    @endswitch
                ">
                    {{ $game->status }}
                </span>
                @if($game->join_code)
                    <span class="fx-badge bg-surface-elev text-white border border-white/15">
                        CODE: {{ $game->join_code }}
                    </span>
                @endif
                <span class="fx-badge bg-surface-elev text-slate-300 border border-white/10">
                    {{ $assignedRoundsCount }}/{{ $effectiveTotalRounds }} Rounds
                </span>
            </div>

            <div class="group flex items-center gap-2.5 bg-surface border border-white/15 hover:border-white/30 focus-within:border-signal rounded-lg px-3.5 py-1.5 max-w-md transition"
                 x-data="{ name: @entangle('gameName') }">
                <label for="game-name-input" class="sr-only">Game Name</label>
                <input id="game-name-input"
                       x-ref="gameNameInput"
                       type="text"
                       wire:model.live.debounce.500ms="gameName"
                       x-model="name"
                       class="bg-transparent border-0 focus:ring-0 focus:outline-none p-0 fx-display text-2xl sm:text-3xl text-white leading-tight w-full min-w-0 placeholder:text-slate-500"
                       placeholder="ENTER GAME NAME...">
                <button type="button"
                        @click="$refs.gameNameInput.focus(); $refs.gameNameInput.select()"
                        class="text-slate-400 group-hover:text-white group-focus-within:text-signal transition shrink-0 cursor-pointer"
                        title="Rename game">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/>
                    </svg>
                </button>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            <a href="{{ route('games.present', $game) }}" target="friction-presentation" class="fx-btn fx-btn-ghost">
                Present
            </a>

            @if($game->status === 'ready')
                <button wire:click="startGame" class="fx-btn fx-btn-safe">
                    Start Game &rarr;
                </button>
            @elseif($game->status === 'playing')
                <a href="{{ route('games.control', $game) }}" class="fx-btn fx-btn-primary">
                    Resume Game &rarr;
                </a>
            @else
                <span class="fx-btn bg-surface text-slate-500 border border-dashed border-white/15 cursor-not-allowed">
                    Setup Incomplete
                </span>
            @endif
        </div>
    </div>

    <!-- 3-Column Balanced Workspace -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
        <!-- Column 1: Players Roster -->
        <section class="lg:col-span-4 xl:col-span-3 fx-card p-4 sm:p-5 flex flex-col gap-4">
            <div class="flex items-center justify-between">
                <div>
                    <p class="fx-kicker">Lobby Roster</p>
                    <h2 class="fx-display text-xl text-white mt-0.5">Players</h2>
                </div>
                <span class="fx-tabular text-xs font-bold text-slate-400">{{ $activePlayers->count() }} active</span>
            </div>

            <div class="space-y-2 max-h-[340px] overflow-y-auto pr-1 custom-scrollbar" id="players-list">
                @forelse($activePlayers as $player)
                    <div class="fx-subcard px-3 py-2.5 flex items-center justify-between gap-2 group" data-player-id="{{ $player->id }}">
                        <div class="flex items-center gap-2.5 min-w-0">
                            <div class="drag-handle cursor-grab text-slate-600 hover:text-slate-300 transition shrink-0">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8h16M4 16h16"/>
                                </svg>
                            </div>
                            <span class="w-2.5 h-2.5 rounded-full shrink-0" style="background-color: {{ $player->color }}"></span>
                            <span class="font-semibold text-sm text-white truncate">{{ $player->name }}</span>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            <span class="fx-badge !text-[10px] !py-0.5 !px-1.5 border {{ $player->isGmCreated() ? 'bg-surface text-slate-400 border-white/10' : ($player->isConnected() ? 'bg-safe/10 text-safe border-safe/30' : 'bg-surface text-slate-500 border-white/10') }}">
                                {{ $player->isGmCreated() ? 'GM' : ($player->isConnected() ? 'Joined' : 'Wait') }}
                            </span>
                            <button wire:click="removePlayer('{{ $player->id }}')"
                                    title="Remove player"
                                    class="text-slate-600 hover:text-friction transition cursor-pointer">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                                </svg>
                            </button>
                        </div>
                    </div>
                @empty
                    <div class="py-8 border border-dashed border-white/15 rounded-lg text-center bg-canvas/50">
                        <p class="fx-kicker">No players yet</p>
                        <p class="text-xs text-slate-500 mt-1">Add manually or share join code</p>
                    </div>
                @endforelse
            </div>

            <div class="pt-3 border-t border-white/10 space-y-2.5">
                <div class="flex gap-2">
                    <input type="text"
                           wire:model="newPlayerName"
                           wire:keydown.enter="addPlayer"
                           placeholder="Add player name..."
                           class="fx-input flex-1">

                    <div class="relative w-10 h-10 shrink-0" x-data="{ color: @entangle('newPlayerColor') }">
                        <input type="color" x-model="color" class="absolute inset-0 w-full h-full opacity-0 cursor-pointer z-10" title="Pick player color">
                        <div class="w-full h-full rounded-md border border-white/20 p-1 bg-canvas">
                            <div class="w-full h-full rounded-sm" :style="`background-color: ${color}`"></div>
                        </div>
                    </div>
                </div>
                <button wire:click="addPlayer" class="fx-btn fx-btn-primary w-full">
                    + Add Player
                </button>
            </div>
        </section>

        <!-- Column 2: Round Roadmap -->
        <section class="lg:col-span-5 xl:col-span-6 fx-card p-4 sm:p-5 flex flex-col gap-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <p class="fx-kicker">Category Lineup</p>
                    <h2 class="fx-display text-xl text-white mt-0.5">Round Roadmap</h2>
                </div>
                <div class="flex items-center gap-2">
                    <button wire:click="tryRandomizeAll" class="fx-btn fx-btn-ghost !py-1.5 !px-3">
                        Randomize All
                    </button>
                    <button wire:click="openCategoryModal" class="fx-btn fx-btn-primary !py-1.5 !px-3">
                        + New Category
                    </button>
                </div>
            </div>

            <!-- Filters -->
            <div class="grid sm:grid-cols-12 gap-2.5">
                <div class="sm:col-span-7 relative">
                    <input type="text"
                           wire:model.live.debounce.200ms="searchQuery"
                           placeholder="Filter categories..."
                           class="fx-input pl-9">
                    <svg class="w-4 h-4 text-slate-500 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                </div>
                <div class="sm:col-span-5">
                    <select wire:model.live="topicFilter" class="fx-input cursor-pointer">
                        <option value="">All Topic Groups</option>
                        @foreach($topics as $topic)
                            <option value="{{ $topic->id }}">{{ $topic->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <!-- Rounds List -->
            <div class="space-y-2 max-h-[380px] overflow-y-auto pr-1 custom-scrollbar">
                @for($i = 1; $i <= max($effectiveTotalRounds, 4); $i++)
                    @php
                        $selectedCategoryId = $roundCategories[$i] ?? null;
                        $isSkeleton = $i > $effectiveTotalRounds;
                        $availableCategories = $categories->filter(function($cat) use ($roundCategories, $i, $selectedCategoryId) {
                            if ($cat->id === $selectedCategoryId) return true;
                            return !in_array($cat->id, array_values($roundCategories));
                        });
                    @endphp

                    <div class="grid grid-cols-[2.25rem_1fr_2.25rem] gap-2 items-center {{ $isSkeleton ? 'opacity-25 pointer-events-none' : '' }}">
                        <div class="h-9 rounded-md flex items-center justify-center fx-tabular text-xs font-bold border {{ $selectedCategoryId ? 'bg-safe/10 border-safe/35 text-safe' : 'bg-canvas border-white/10 text-slate-500' }}">
                            {{ str_pad((string) $i, 2, '0', STR_PAD_LEFT) }}
                        </div>

                        @if($isSkeleton)
                            <div class="h-9 rounded-md border border-dashed border-white/15 bg-canvas/50 flex items-center px-3">
                                <span class="text-xs text-slate-600">Add more players to unlock</span>
                            </div>
                            <div class="h-9 rounded-md border border-white/10 bg-canvas/50"></div>
                        @else
                            <div class="relative min-w-0">
                                <select wire:change="setRoundCategory({{ $i }}, $event.target.value)"
                                        class="fx-input !py-2 pr-8 text-sm truncate cursor-pointer appearance-none {{ $selectedCategoryId ? 'border-white/20 text-white' : 'border-dashed border-white/15 text-slate-500' }}">
                                    <option value="">Select category...</option>
                                    @foreach($availableCategories as $category)
                                        <option value="{{ $category->id }}" {{ $selectedCategoryId === $category->id ? 'selected' : '' }}>
                                            {{ $category->title }}
                                        </option>
                                    @endforeach
                                    <option value="__new__">+ Create New Category</option>
                                </select>
                                <svg class="w-4 h-4 text-slate-500 absolute right-2.5 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                                </svg>
                            </div>

                            <button wire:click="randomCategory({{ $i }})"
                                    title="Pick random category"
                                    class="h-9 w-9 fx-btn fx-btn-ghost !p-0">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <rect x="3" y="3" width="18" height="18" rx="3"/>
                                    <circle cx="8.5" cy="8.5" r="1.2" fill="currentColor"/>
                                    <circle cx="15.5" cy="15.5" r="1.2" fill="currentColor"/>
                                </svg>
                            </button>
                        @endif
                    </div>
                @endfor
            </div>

            <!-- Join URL strip -->
            <div class="fx-subcard px-3.5 py-2.5 flex flex-wrap items-center justify-between gap-2 text-xs">
                <div class="text-slate-400">
                    Join URL: <span class="fx-tabular text-white font-semibold">{{ request()->getSchemeAndHttpHost() }}/join</span>
                </div>
                @if($game->join_code)
                    <span class="fx-tabular font-bold text-signal">{{ $game->join_code }}</span>
                @endif
            </div>
        </section>

        <!-- Column 3: Match Rules & Scoring -->
        <section class="lg:col-span-3 fx-card p-4 sm:p-5 flex flex-col gap-4">
            <div class="flex items-center justify-between">
                <div>
                    <p class="fx-kicker">Match Rules</p>
                    <h2 class="fx-display text-xl text-white mt-0.5">Scoring</h2>
                </div>
                <button wire:click="confirmReset"
                        title="Reset scores and progress"
                        class="fx-btn fx-btn-subtle !py-1.5 !px-2.5">
                    Reset
                </button>
            </div>

            <div class="grid grid-cols-2 gap-2.5">
                <label class="fx-subcard p-3 flex flex-col gap-1 cursor-text">
                    <span class="text-[11px] font-medium text-slate-400">Top Answers</span>
                    <input type="number" wire:model.live="topAnswersCount"
                           class="bg-transparent border-0 p-0 fx-tabular text-xl font-extrabold text-safe focus:ring-0 focus:outline-none w-full">
                </label>

                <label class="fx-subcard p-3 flex flex-col gap-1 cursor-text">
                    <span class="text-[11px] font-medium text-slate-400">Double Mult</span>
                    <input type="number" wire:model.live="doubleMultiplier"
                           class="bg-transparent border-0 p-0 fx-tabular text-xl font-extrabold text-gold focus:ring-0 focus:outline-none w-full">
                </label>

                <label class="fx-subcard p-3 flex flex-col gap-1 cursor-text">
                    <span class="text-[11px] font-medium text-slate-400">Friction Penalty</span>
                    <input type="number" wire:model.live="frictionPenalty"
                           class="bg-transparent border-0 p-0 fx-tabular text-xl font-extrabold text-friction focus:ring-0 focus:outline-none w-full">
                </label>

                <label class="fx-subcard p-3 flex flex-col gap-1 cursor-text">
                    <span class="text-[11px] font-medium text-slate-400">Off-List Penalty</span>
                    <input type="number" wire:model.live="notOnListPenalty"
                           class="bg-transparent border-0 p-0 fx-tabular text-xl font-extrabold text-friction focus:ring-0 focus:outline-none w-full">
                </label>

                <label class="fx-subcard p-3 flex flex-col gap-1 cursor-text">
                    <span class="text-[11px] font-medium text-slate-400">Rounds / Player</span>
                    <input type="number" wire:model.live="roundsPerPlayer"
                           class="bg-transparent border-0 p-0 fx-tabular text-xl font-extrabold text-white focus:ring-0 focus:outline-none w-full">
                </label>

                <label class="fx-subcard p-3 flex flex-col gap-1 cursor-text">
                    <span class="text-[11px] font-medium text-slate-400">Doubles / Player</span>
                    <input type="number" wire:model.live="doublesPerPlayer"
                           class="bg-transparent border-0 p-0 fx-tabular text-xl font-extrabold text-gold focus:ring-0 focus:outline-none w-full">
                </label>
            </div>

            <div class="fx-friction-card p-3 text-xs text-slate-200 leading-relaxed">
                <span class="fx-kicker !text-friction block mb-1">Friction Zone</span>
                Answers #1–#{{ $topAnswersCount }} score their rank. Ranks #{{ $topAnswersCount + 1 }}–#15 trigger <strong class="text-white">{{ $frictionPenalty }} pts</strong>.
            </div>
        </section>
    </div>

    <!-- Create Category Modal (compact & proportional) -->
    @if($showCategoryModal)
        <div class="fixed inset-0 z-[100] flex items-center justify-center p-4">
            <div class="fixed inset-0 bg-black/80" wire:click="closeCategoryModal"></div>
            <div class="relative fx-card w-full max-w-2xl max-h-[90vh] overflow-hidden flex flex-col">
                <div class="px-5 py-3.5 border-b border-white/10 flex justify-between items-center bg-surface-elev">
                    <div>
                        <p class="fx-kicker">Quick Create</p>
                        <h3 class="fx-display text-xl text-white">New Category</h3>
                    </div>
                    <button wire:click="closeCategoryModal" class="text-slate-400 hover:text-white text-xl leading-none cursor-pointer">&times;</button>
                </div>

                <form wire:submit="saveCategory" class="flex-1 overflow-y-auto p-5 space-y-5 custom-scrollbar">
                    <div class="grid sm:grid-cols-12 gap-3">
                        <div class="sm:col-span-7">
                            <label class="block fx-kicker mb-1">Category Title</label>
                            <input type="text" wire:model="categoryTitle" placeholder="e.g. Top 10 Highest-Grossing Games" class="fx-input">
                        </div>
                        <div class="sm:col-span-5">
                            <label class="block fx-kicker mb-1">Topic Group</label>
                            <select wire:model.live="categoryTopicId" class="fx-input cursor-pointer">
                                <option value="">No Topic Group</option>
                                @foreach($topics as $topic)
                                    <option value="{{ $topic->id }}">{{ $topic->name }}</option>
                                @endforeach
                                <option value="__new__">+ Create New Topic...</option>
                            </select>
                        </div>
                    </div>

                    @if($categoryTopicId === '__new__')
                        <div>
                            <label class="block fx-kicker mb-1">New Topic Name</label>
                            <input type="text" wire:model="newTopicName" placeholder="e.g. Video Games" class="fx-input">
                        </div>
                    @endif

                    <div class="fx-subcard p-3.5 space-y-2">
                        <div class="flex items-center justify-between">
                            <label class="fx-kicker text-signal">Smart Paste Import</label>
                            <button type="button" wire:click="parseBulkAnswers" class="fx-btn fx-btn-primary !py-1 !px-3">Parse List</button>
                        </div>
                        <textarea wire:model="bulkAnswers" rows="3" placeholder="1. Item One: 100&#10;2. Item Two: 95..." class="fx-input text-xs resize-none"></textarea>
                    </div>

                    <div class="space-y-2">
                        <h4 class="fx-kicker text-safe">Top 10 Answers</h4>
                        <div class="space-y-1.5">
                            @for($i = 1; $i <= 10; $i++)
                                <div class="grid grid-cols-[2rem_1fr_7rem] gap-2 items-center">
                                    <span class="fx-tabular text-xs font-bold text-slate-500 text-right">#{{ $i }}</span>
                                    <input type="text" wire:model="categoryAnswers.{{ $i }}" placeholder="Answer #{{ $i }}" class="fx-input !py-1.5 text-sm">
                                    <input type="text" wire:model="categoryAnswerStats.{{ $i }}" placeholder="Stat" class="fx-input !py-1.5 text-xs">
                                </div>
                            @endfor
                        </div>
                    </div>

                    <div class="space-y-2 pt-2 border-t border-white/10">
                        <h4 class="fx-kicker !text-friction">Friction Answers (#11–#15 Optional)</h4>
                        <div class="space-y-1.5">
                            @for($i = 11; $i <= 15; $i++)
                                <div class="grid grid-cols-[2rem_1fr_7rem] gap-2 items-center">
                                    <span class="fx-tabular text-xs font-bold text-friction text-right">#{{ $i }}</span>
                                    <input type="text" wire:model="categoryAnswers.{{ $i }}" placeholder="Friction #{{ $i }}" class="fx-input !py-1.5 text-sm border-friction/25">
                                    <input type="text" wire:model="categoryAnswerStats.{{ $i }}" placeholder="Stat" class="fx-input !py-1.5 text-xs">
                                </div>
                            @endfor
                        </div>
                    </div>

                    <div class="flex justify-end gap-2.5 pt-3 border-t border-white/10">
                        <button type="button" wire:click="closeCategoryModal" class="fx-btn fx-btn-ghost">Cancel</button>
                        <button type="submit" class="fx-btn fx-btn-primary">Save Category</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <!-- Shuffle Confirmation Modal -->
    @if($showRandomizeModal)
        <div class="fixed inset-0 z-[100] flex items-center justify-center p-4">
            <div class="fixed inset-0 bg-black/75" wire:click="closeRandomizeModal"></div>
            <div class="relative fx-card w-full max-w-sm overflow-hidden">
                <div class="px-5 py-3.5 border-b border-white/10 bg-surface-elev">
                    <h3 class="fx-display text-lg text-white">Randomize All Rounds?</h3>
                </div>
                <div class="p-5">
                    <p class="text-sm text-slate-300 mb-5">This will replace all currently assigned round categories with random selections.</p>
                    <div class="flex justify-end gap-2.5">
                        <button wire:click="closeRandomizeModal" class="fx-btn fx-btn-ghost">Cancel</button>
                        <button wire:click="randomizeAllCategories" class="fx-btn fx-btn-primary">Confirm Shuffle</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- Reset Confirmation Modal -->
    @if($showResetModal)
        <div class="fixed inset-0 z-[100] flex items-center justify-center p-4">
            <div class="fixed inset-0 bg-black/75" wire:click="closeResetModal"></div>
            <div class="relative fx-card w-full max-w-sm overflow-hidden">
                <div class="px-5 py-3.5 border-b border-white/10 bg-surface-elev">
                    <h3 class="fx-display text-lg text-friction">Reset Session Data?</h3>
                </div>
                <div class="p-5">
                    <p class="text-sm text-slate-300 mb-5">This clears all player scores and round progress while keeping your players and categories.</p>
                    <div class="flex justify-end gap-2.5">
                        <button wire:click="closeResetModal" class="fx-btn fx-btn-ghost">Cancel</button>
                        <button wire:click="resetGame" class="fx-btn fx-btn-danger">Confirm Reset</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <script data-navigate-once>
        document.addEventListener('livewire:initialized', function() {
            var gameId = '{{ $game->id }}';
            var channel = new BroadcastChannel('friction-game-' + gameId);

            Livewire.on('game-reset', function(params) {
                channel.postMessage({ type: 'reset' });
            });

            document.addEventListener('game-state-updated', function(event) {
                var state = event.detail.state || event.detail;
                channel.postMessage(state);
            });

            channel.onmessage = function(event) {
                if (event.data && event.data.type === 'request-state') {
                    var component = Livewire.all()[0];
                    if (component && component.$wire.broadcastLobbyState) {
                        component.$wire.broadcastLobbyState();
                    }
                }
            };

            var echoAttempts = 0;
            function attachLobbyEcho() {
                if (window.Echo) {
                    window.Echo.channel('game.' + gameId)
                        .listen('.player.joined', function(e) {
                            var component = Livewire.all()[0];
                            if (component && component.$wire) {
                                component.$wire.$refresh().then(function() {
                                    if (component.$wire.broadcastLobbyState) {
                                        component.$wire.broadcastLobbyState();
                                    }
                                });
                            }
                        })
                        .listen('.player.left', function(e) {
                            var component = Livewire.all()[0];
                            if (component && component.$wire) {
                                component.$wire.$refresh().then(function() {
                                    if (component.$wire.broadcastLobbyState) {
                                        component.$wire.broadcastLobbyState();
                                    }
                                });
                            }
                        });
                } else if (echoAttempts < 50) {
                    echoAttempts++;
                    setTimeout(attachLobbyEcho, 100);
                }
            }
            attachLobbyEcho();
        });
    </script>
</div>
