<?php

use App\Models\Game;
use App\Models\Player;
use App\Models\PlayerSession;
use App\Models\TeamMember;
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
    public string $gameMode = 'classic';
    public int $totalRoundsSetting = 10;
    public string $newPlayerName = '';
    public string $newPlayerColor = '#3B82F6';
    public string $newMemberName = '';

    public array $roundCategories = [];

    public int $topAnswersCount;
    public int $frictionPenalty;
    public int $notOnListPenalty;
    public int $roundsPerPlayer;
    public int $doubleMultiplier;
    public int $doublesPerPlayer;
    public int $maxAnswersPerCategory;
    public int $thinkingTime;
    public int $turnTime;

    public bool $showAdvanced = false;

    public array $excludedTopicIds = [];
    public string $searchQuery = '';

    public bool $showCategoryModal = false;
    public string $categoryTitle = '';
    public string $categorySource = '';
    public string $categoryAsOf = '';
    public string $categoryDescription = '';
    public ?string $categoryTopicId = null;
    public string $newTopicName = '';
    public array $categoryAnswers = [];
    public array $categoryAnswerStats = [];
    public string $bulkAnswers = '';

    public bool $showRandomizeModal = false;
    public bool $showResetModal = false;
    public bool $showColorModal = false;
    public ?string $colorTargetPlayerId = null;

    public function mount(Game $game): void
    {
        abort_unless($game->user_id === auth()->id(), 403);
        $this->game = $game->load(['players', 'teamMembers', 'rounds.category']);
        $this->gameName = $game->name;
        $this->gameMode = $game->mode ?? 'classic';
        $this->totalRoundsSetting = max(1, (int) ($game->total_rounds ?: 10));
        $this->newPlayerColor = Player::nextAvailableColor(
            $this->game->players->filter(fn($p) => $p->isActive())->pluck('color')
        );

        $this->topAnswersCount = $game->top_answers_count;
        $this->frictionPenalty = $game->friction_penalty;
        $this->notOnListPenalty = $game->not_on_list_penalty;
        $this->roundsPerPlayer = $game->rounds_per_player;
        $this->doubleMultiplier = $game->double_multiplier;
        $this->doublesPerPlayer = $game->doubles_per_player;
        $this->maxAnswersPerCategory = $game->max_answers_per_category;
        $this->thinkingTime = $game->thinking_time ?? 60;
        $this->turnTime = $game->turn_time ?? 15;

        $this->fixPlayerPositions();

        foreach ($game->rounds as $round) {
            $this->roundCategories[$round->round_number] = $round->category_id;
        }

        $this->resetCategoryForm();
        $this->checkReady();
    }

    public function setGameMode(string $mode): void
    {
        if (!in_array($mode, ['classic', 'blind', 'team'], true) || $mode === $this->gameMode) {
            return;
        }

        $previousMode = $this->gameMode;
        $this->gameMode = $mode;

        if ($mode === 'classic') {
            $this->thinkingTime = 60;
            $this->turnTime = 15;
            $this->doublesPerPlayer = 1;
            $this->game->update([
                'mode' => 'classic',
                'allow_duplicates' => false,
                'thinking_time' => $this->thinkingTime,
                'turn_time' => $this->turnTime,
                'doubles_per_player' => $this->doublesPerPlayer,
            ]);
        } elseif ($mode === 'blind') {
            $this->thinkingTime = 45;
            $this->turnTime = 0;
            $this->doublesPerPlayer = 1;
            $this->totalRoundsSetting = max(1, min(30, $this->totalRoundsSetting ?: 10));
            $this->game->update([
                'mode' => 'blind',
                'allow_duplicates' => true,
                'thinking_time' => $this->thinkingTime,
                'turn_time' => $this->turnTime,
                'doubles_per_player' => $this->doublesPerPlayer,
                'total_rounds' => $this->totalRoundsSetting,
            ]);
        } elseif ($mode === 'team') {
            $this->thinkingTime = 90;
            $this->turnTime = 30;
            $this->doublesPerPlayer = 2;
            $this->game->update([
                'mode' => 'team',
                'allow_duplicates' => false,
                'thinking_time' => $this->thinkingTime,
                'turn_time' => $this->turnTime,
                'doubles_per_player' => $this->doublesPerPlayer,
            ]);
        }

        // Preserve connected & GM-added players across Team <-> Solo/Blind mode switches
        if ($previousMode === 'team' && $mode !== 'team') {
            $members = $this->game->teamMembers()->whereNull('removed_at')->orderBy('created_at')->get();
            if ($members->isNotEmpty()) {
                // Remove old Team seats and promote each TeamMember to a solo Player seat
                $this->game->players()->delete();
                $usedColors = [];
                foreach ($members as $idx => $member) {
                    $color = Player::nextAvailableColor($usedColors);
                    $usedColors[] = $color;

                    $newPlayer = $this->game->players()->create([
                        'name' => $member->name,
                        'color' => $color,
                        'position' => $idx + 1,
                        'total_score' => 0,
                        'double_used' => false,
                    ]);

                    if ($member->session_token) {
                        PlayerSession::create([
                            'player_id' => $newPlayer->id,
                            'game_id' => $this->game->id,
                            'session_token' => $member->session_token,
                            'last_seen_at' => $member->last_seen_at ?? now(),
                            'user_agent' => $member->user_agent,
                        ]);
                    }
                }
                $this->game->teamMembers()->delete();
            }
        } elseif ($previousMode !== 'team' && $mode === 'team') {
            $soloPlayers = $this->game->players()->whereNull('removed_at')->orderBy('position')->with('sessions')->get();
            if ($soloPlayers->isNotEmpty()) {
                foreach ($soloPlayers as $solo) {
                    $latestSession = $solo->sessions->sortByDesc('last_seen_at')->first();
                    $this->game->teamMembers()->create([
                        'player_id' => null,
                        'name' => mb_substr($solo->name, 0, 60),
                        'session_token' => $latestSession?->session_token,
                        'last_seen_at' => $latestSession?->last_seen_at,
                        'user_agent' => $latestSession?->user_agent,
                    ]);
                }
                $this->game->players()->delete();
            }
        }

        $this->game->refresh();
        $this->game->load(['players', 'teamMembers']);
        $this->game->recalculateFromPlayers();
        $this->game->refresh();
        $this->newPlayerColor = Player::nextAvailableColor(
            $this->game->players->filter(fn($p) => $p->isActive())->pluck('color')
        );
        $this->checkReady();

        if ($this->game->join_code) {
            $this->broadcastLobbyState();
        }
    }

    public function renameTeam(string $playerId, string $name): void
    {
        $clean = trim($name);
        if ($clean === '') return;

        $player = $this->game->players()->find($playerId);
        if ($player) {
            $player->update(['name' => mb_substr($clean, 0, 100)]);
            $this->game->refresh();
            if ($this->game->join_code) {
                $this->broadcastLobbyState();
            }
        }
    }

    public function renameMember(string $memberId, string $name): void
    {
        $clean = trim($name);
        if ($clean === '') return;

        $member = $this->game->teamMembers()->find($memberId);
        if ($member) {
            $member->update(['name' => mb_substr($clean, 0, 60)]);
            $this->game->load(['players', 'teamMembers']);
            if ($this->game->join_code) {
                $this->broadcastLobbyState();
            }
        }
    }

    public function addMember(): void
    {
        $clean = trim($this->newMemberName);
        if ($clean === '') return;

        $activeTeams = $this->game->players()
            ->whereNull('removed_at')
            ->orderBy('position')
            ->withCount(['teamMembers as active_members_count' => fn ($q) => $q->whereNull('removed_at')])
            ->get();

        // Auto-assign to the team with the fewest active members (GM can reassign or randomize anytime)
        $targetTeam = $activeTeams
            ->sortBy(fn ($t) => sprintf('%04d-%04d', $t->active_members_count ?? 0, $t->position))
            ->first();

        $this->game->teamMembers()->create([
            'player_id' => $targetTeam?->id,
            'name' => mb_substr($clean, 0, 60),
        ]);

        $this->newMemberName = '';
        $this->game->load(['players', 'teamMembers']);

        if ($this->game->join_code) {
            $this->broadcastLobbyState();
        }
    }

    public function assignMemberToTeam(string $memberId, ?string $teamId): void
    {
        $member = $this->game->teamMembers()->find($memberId);
        if (!$member) return;

        $validTeamId = $teamId ? $this->game->players()->where('id', $teamId)->value('id') : null;
        $member->update(['player_id' => $validTeamId]);
        $this->game->load(['players', 'teamMembers']);

        if ($this->game->join_code) {
            $this->broadcastLobbyState();
        }
    }

    public function removeMember(string $memberId): void
    {
        $this->game->teamMembers()->where('id', $memberId)->delete();
        $this->game->load(['players', 'teamMembers']);

        if ($this->game->join_code) {
            $this->broadcastLobbyState();
        }
    }

    public function randomizeTeams(): void
    {
        $teams = $this->game->players()->whereNull('removed_at')->orderBy('position')->get();
        if ($teams->isEmpty()) return;

        $members = $this->game->teamMembers()->whereNull('removed_at')->get()->shuffle()->values();
        foreach ($members as $index => $member) {
            $targetTeam = $teams[$index % $teams->count()];
            $member->update(['player_id' => $targetTeam->id]);
        }

        $this->game->load(['players', 'teamMembers']);
        if ($this->game->join_code) {
            $this->broadcastLobbyState();
        }
    }

    public function getEffectiveTotalRounds(): int
    {
        if ($this->gameMode === 'blind') {
            return max(1, (int) $this->totalRoundsSetting);
        }

        $activeCount = $this->game->players->filter(fn($p) => !$p->isRemoved())->count();
        return $activeCount * ($this->roundsPerPlayer ?: 2);
    }

    public function updatedGameName(): void
    {
        $this->game->update(['name' => $this->gameName]);
    }

    public function updated($property): void
    {
        if (in_array($property, [
            'topAnswersCount', 'frictionPenalty', 'notOnListPenalty', 
            'roundsPerPlayer', 'totalRoundsSetting', 'doubleMultiplier', 'doublesPerPlayer', 
            'maxAnswersPerCategory', 'thinkingTime', 'turnTime'
        ])) {
            $this->thinkingTime = max(0, min(180, (int) $this->thinkingTime));
            $this->turnTime = max(0, min(120, (int) $this->turnTime));
            $this->totalRoundsSetting = max(1, min(30, (int) $this->totalRoundsSetting));
            $this->persistScoringSettings();
        }
    }

    public function adjustSetting(string $property, int $delta): void
    {
        $bounds = [
            'topAnswersCount' => [1, 15],
            'doubleMultiplier' => [1, 5],
            'frictionPenalty' => [-20, 0],
            'notOnListPenalty' => [-20, 0],
            'roundsPerPlayer' => [1, 10],
            'totalRoundsSetting' => [1, 30],
            'doublesPerPlayer' => [0, 5],
            'thinkingTime' => [0, 180],
            'turnTime' => [0, 120],
        ];

        if (!isset($bounds[$property])) {
            return;
        }

        [$min, $max] = $bounds[$property];
        $this->{$property} = max($min, min($max, ((int) $this->{$property}) + $delta));
        $this->persistScoringSettings();
    }

    private function persistScoringSettings(): void
    {
        $updates = [
            'top_answers_count' => $this->topAnswersCount,
            'friction_penalty' => $this->frictionPenalty,
            'not_on_list_penalty' => $this->notOnListPenalty,
            'rounds_per_player' => $this->roundsPerPlayer,
            'double_multiplier' => $this->doubleMultiplier,
            'doubles_per_player' => $this->doublesPerPlayer,
            'max_answers_per_category' => $this->maxAnswersPerCategory,
            'thinking_time' => $this->thinkingTime,
            'turn_time' => $this->turnTime,
        ];

        if ($this->gameMode === 'blind') {
            $updates['total_rounds'] = $this->totalRoundsSetting;
        }

        $this->game->update($updates);

        $this->game->recalculateFromPlayers();
        $this->game->refresh();
        $this->checkReady();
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

        $topics = $user->topics()->orderBy('name')->get();
        $categories = $this->applyTopicFilter(clone $baseQuery, $topics)
            ->when($this->searchQuery, fn($q) => $q->where('title', 'like', "%{$this->searchQuery}%"))
            ->orderBy('title')
            ->get();

        // Ensure already-assigned categories remain selectable in their own slot even if their topic is hidden
        $assignedIds = array_values(array_filter($this->roundCategories));
        if (!empty($assignedIds)) {
            $missingAssigned = $user->categories()
                ->with('topic')
                ->whereIn('id', $assignedIds)
                ->whereNotIn('id', $categories->pluck('id')->all())
                ->get();
            if ($missingAssigned->isNotEmpty()) {
                $categories = $categories->concat($missingAssigned)->sortBy('title')->values();
            }
        }

        $activePlayers = $this->game->players->filter(fn($p) => !$p->isRemoved())->sortBy('position')->values();
        $effectivePlayerCount = $activePlayers->count();
        $effectiveTotalRounds = $this->getEffectiveTotalRounds();
        $activeTeamMembers = $this->gameMode === 'team'
            ? $this->game->teamMembers()->whereNull('removed_at')->orderBy('created_at')->get()
            : collect();

        return [
            'categories' => $categories,
            'totalCategories' => $totalCategories,
            'topics' => $topics,
            'effectivePlayerCount' => $effectivePlayerCount,
            'effectiveTotalRounds' => $effectiveTotalRounds,
            'activePlayers' => $activePlayers,
            'activeTeamMembers' => $activeTeamMembers,
        ];
    }

    private function applyTopicFilter($query, $allTopics = null)
    {
        if (empty($this->excludedTopicIds)) {
            return $query;
        }

        $allTopicIds = ($allTopics ?? auth()->user()->topics()->get(['id']))->pluck('id')->all();
        $includedIds = array_values(array_diff($allTopicIds, $this->excludedTopicIds));

        // If user clicked "None" and hasn't picked any topics yet, return empty set
        if (!empty($allTopicIds) && empty($includedIds)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function ($q) {
            $q->whereNull('topic_id')
              ->orWhereNotIn('topic_id', $this->excludedTopicIds);
        });
    }

    public function toggleTopicTag(string $topicId): void
    {
        if (in_array($topicId, $this->excludedTopicIds, true)) {
            $this->excludedTopicIds = array_values(array_diff($this->excludedTopicIds, [$topicId]));
        } else {
            $this->excludedTopicIds[] = $topicId;
        }
    }

    public function selectAllTopics(): void
    {
        $this->excludedTopicIds = [];
    }

    public function clearAllTopics(): void
    {
        $this->excludedTopicIds = auth()->user()->topics()->pluck('id')->all();
    }

    public function clearFilters(): void
    {
        $this->excludedTopicIds = [];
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
        $this->categorySource = '';
        $this->categoryAsOf = '';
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
            'categorySource' => 'required|string|max:255',
            'categoryAsOf' => 'required|string|max:100',
            'categoryDescription' => 'nullable|string',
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
        ], [
            'categorySource.required' => 'Please enter a ranking source (e.g. Box Office Mojo, USDA).',
            'categoryAsOf.required' => 'Please enter an "As Of" date or timeframe (e.g. Dec 2024, All-Time).',
        ]);

        $topicId = $this->categoryTopicId;
        if ($this->categoryTopicId === '__new__' && !empty($this->newTopicName)) {
            $topic = auth()->user()->topics()->create(['name' => trim($this->newTopicName)]);
            $topicId = $topic->id;
        }

        $category = auth()->user()->categories()->create([
            'title' => trim($this->categoryTitle),
            'source' => trim($this->categorySource),
            'as_of' => trim($this->categoryAsOf),
            'description' => trim($this->categoryDescription) ?: null,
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
        $this->newPlayerColor = Player::nextAvailableColor(
            $this->game->players->filter(fn($p) => $p->isActive())->pluck('color')
        );
        $this->checkReady();

        if ($this->game->join_code) {
            $this->broadcastLobbyState();
        }
    }

    public function openColorModal(?string $playerId = null): void
    {
        $this->colorTargetPlayerId = $playerId;
        $this->showColorModal = true;
    }

    public function closeColorModal(): void
    {
        $this->showColorModal = false;
        $this->colorTargetPlayerId = null;
    }

    public function selectColor(string $hex): void
    {
        if (!array_key_exists($hex, Player::COLOR_PALETTE)) {
            $this->closeColorModal();
            return;
        }

        if ($this->colorTargetPlayerId) {
            $player = $this->game->players()->find($this->colorTargetPlayerId);
            if ($player) {
                $player->update(['color' => $hex]);
                $this->game->refresh();
                if ($this->game->join_code) {
                    $this->broadcastLobbyState();
                }
            }
        } else {
            $this->newPlayerColor = $hex;
        }

        $this->closeColorModal();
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

        $availableQuery = auth()->user()->categories()->with('topic')
            ->whereHas('answers', function ($q) {
                $q->where('position', '<=', 10);
            }, '>=', 10);
        $available = $this->applyTopicFilter($availableQuery)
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
        $effectiveTotalRounds = $this->getEffectiveTotalRounds();

        $availableQuery = auth()->user()->categories()->with('topic')
            ->whereHas('answers', function ($q) {
                $q->where('position', '<=', 10);
            }, '>=', 10);
        $available = $this->applyTopicFilter($availableQuery)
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
        $this->game->load(['players', 'teamMembers']);
        if ($this->game->join_code) {
            $this->broadcastLobbyState();
        }
        $this->checkReady();
    }

    public function checkReady(): void
    {
        $activePlayers = $this->game->players->filter(fn($p) => !$p->isRemoved());
        $effectivePlayerCount = $activePlayers->count();
        $effectiveTotalRounds = $this->getEffectiveTotalRounds();

        if ($this->game->player_count !== $effectivePlayerCount || (!$this->game->isBlindMode() && $this->game->total_rounds !== $effectiveTotalRounds)) {
            $this->game->recalculateFromPlayers();
            $this->game->refresh();
        }

        if ($this->gameMode === 'blind' && $this->game->total_rounds !== $effectiveTotalRounds) {
            $this->game->update(['total_rounds' => $effectiveTotalRounds]);
            $this->game->refresh();
        }

        $hasPlayers = $effectivePlayerCount > 0;
        $roundsReady = $effectiveTotalRounds > 0 && $this->game->rounds()->count() >= $effectiveTotalRounds;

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

        $effectiveTotalRounds = max(
            $this->getEffectiveTotalRounds(),
            (int) ($this->game->rounds()->max('round_number') ?? 0)
        );
        $this->game->update([
            'current_round' => 1,
            'total_rounds' => $effectiveTotalRounds,
        ]);
        $this->game->refresh();
        $this->getStateMachine()->startGame();
        $this->redirect(route('games.control', $this->game));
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

<div class="max-w-[105rem] mx-auto px-4 sm:px-6 lg:px-8 xl:px-10 py-3 sm:py-4 lg:min-h-[calc(100vh-3.5rem)] lg:flex lg:flex-col lg:justify-center" wire:poll.3s="refreshPlayerStatus">
    @php
        $assignedRoundsCount = collect(range(1, max($effectiveTotalRounds, 1)))
            ->filter(fn($idx) => !empty($roundCategories[$idx]))
            ->count();
        $baseUrl = join_base_url();
        $joinUrl = $baseUrl . '/join';
        $fullJoinUrl = $game->join_code ? $baseUrl . '/join/' . $game->join_code : $joinUrl;
        $usedPlayerColors = $activePlayers->pluck('color')->map(fn($c) => strtoupper($c))->all();
        $activeColorModalValue = $colorTargetPlayerId
            ? strtoupper((string) ($activePlayers->firstWhere('id', $colorTargetPlayerId)?->color ?? ''))
            : strtoupper($newPlayerColor);
        $roundsProgressPct = $effectiveTotalRounds > 0
            ? min(100, (int) round(($assignedRoundsCount / $effectiveTotalRounds) * 100))
            : 0;
    @endphp

    <!-- Compact Top Action Bar -->
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <div class="flex flex-wrap items-center gap-2.5">
            <a href="{{ route('games.index') }}" class="fx-back-btn">
                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M15 19l-7-7 7-7"/>
                </svg>
                <span>Games</span>
            </a>

            <span class="h-5 w-px bg-white/15 hidden sm:inline-block" aria-hidden="true"></span>

            <div class="flex flex-wrap items-center gap-2">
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
        </div>

        <div class="flex items-center gap-2.5 shrink-0">
            <a href="{{ route('games.present', $game) }}" target="friction-presentation" class="fx-btn fx-btn-primary">
                Present
            </a>

            <span class="h-5 w-px bg-white/15 hidden sm:inline-block" aria-hidden="true"></span>

            @if($game->status === 'ready')
                <button wire:click="startGame" class="fx-btn fx-btn-safe">
                    Start Game &rarr;
                </button>
            @elseif($game->status === 'playing')
                <a href="{{ route('games.control', $game) }}" class="fx-btn fx-btn-safe">
                    Resume Game &rarr;
                </a>
            @else
                <span class="fx-btn bg-surface text-slate-500 border border-dashed border-white/15 cursor-not-allowed">
                    Setup Incomplete
                </span>
            @endif
        </div>
    </div>

    <!-- 3-Column Balanced Broadcast Workspace -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-stretch">
        <!-- Column 1: Game Title + Players Roster + Lobby Join QR -->
        <div class="lg:col-span-4 xl:col-span-3 flex flex-col gap-3.5 min-w-0">
            <div class="group fx-card flex items-center gap-2.5 hover:border-white/30 focus-within:!border-signal px-4 py-2.5 w-full transition"
                 x-data="{ name: @entangle('gameName') }">
                <label for="game-name-input" class="sr-only">Game Name</label>
                <input id="game-name-input"
                       x-ref="gameNameInput"
                       type="text"
                       wire:model.live.debounce.500ms="gameName"
                       x-model="name"
                       class="bg-transparent border-0 focus:ring-0 focus:outline-none p-0 font-display font-extrabold tracking-tight text-2xl text-white leading-tight w-full min-w-0 placeholder:text-slate-500"
                       placeholder="Enter game name...">
                <button type="button"
                        @click="$refs.gameNameInput.focus(); $refs.gameNameInput.select()"
                        class="text-slate-400 group-hover:text-white group-focus-within:text-signal transition shrink-0 cursor-pointer"
                        title="Rename game">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/>
                    </svg>
                </button>
            </div>

            <section class="fx-card p-4 sm:p-5 flex-1 flex flex-col gap-3.5">
            @php
                $isTeamMode = $gameMode === 'team';
                $memberCountByTeam = $isTeamMode
                    ? $activeTeamMembers->whereNotNull('player_id')->groupBy('player_id')->map->count()
                    : collect();
                $teamAssignOptions = $isTeamMode
                    ? array_merge(
                        [['value' => '', 'label' => 'Unassigned']],
                        $activePlayers->map(fn($t) => ['value' => $t->id, 'label' => $t->name])->values()->all()
                    )
                    : [];
            @endphp

            <div class="flex items-center justify-between gap-2">
                <div>
                    <p class="fx-kicker">Lobby Roster</p>
                    <h2 class="fx-display text-xl text-white mt-0.5">{{ $isTeamMode ? 'Teams' : 'Players' }}</h2>
                </div>
                <div class="flex items-center gap-2">
                    @if($isTeamMode && $activeTeamMembers->isNotEmpty() && $activePlayers->count() > 1)
                        <button type="button"
                                wire:click="randomizeTeams"
                                title="Shuffle all joined players evenly across teams"
                                class="fx-btn fx-btn-ghost !py-1 !px-2.5 !text-[10px]">
                            Randomize
                        </button>
                    @endif
                    <span class="fx-tabular text-xs font-bold text-slate-400">
                        {{ $activePlayers->count() }} {{ $isTeamMode ? \Illuminate\Support\Str::plural('team', $activePlayers->count()) : 'active' }}
                    </span>
                </div>
            </div>

            <div class="space-y-2 {{ $isTeamMode ? 'max-h-[190px]' : 'max-h-[260px]' }} overflow-y-auto pr-1 custom-scrollbar" id="players-list">
                @forelse($activePlayers as $player)
                    <div wire:key="seat-row-{{ $player->id }}" class="fx-subcard px-3 py-2 flex items-center justify-between gap-2 group" data-player-id="{{ $player->id }}">
                        <div class="flex items-center gap-2.5 min-w-0 flex-1">
                            <div class="drag-handle cursor-grab text-slate-600 hover:text-slate-300 transition shrink-0">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8h16M4 16h16"/>
                                </svg>
                            </div>
                            <button type="button"
                                    wire:click="openColorModal('{{ $player->id }}')"
                                    title="Change {{ $isTeamMode ? 'team' : 'player' }} color"
                                    class="w-4 h-4 rounded-full shrink-0 ring-1 ring-white/25 hover:ring-2 hover:ring-white hover:scale-110 transition cursor-pointer"
                                    style="background-color: {{ $player->color }}"></button>
                            <div class="flex items-center gap-1.5 min-w-0 flex-1" x-data>
                                <input type="text"
                                       x-ref="seatInput"
                                       value="{{ $player->name }}"
                                       @change="$wire.renameTeam('{{ $player->id }}', $event.target.value)"
                                       @keydown.enter.prevent="$event.target.blur()"
                                       title="Click to rename {{ $isTeamMode ? 'team' : 'player' }}"
                                       class="bg-transparent border-0 border-b border-transparent hover:border-white/25 focus:border-signal p-0 pb-0.5 focus:ring-0 focus:outline-none font-semibold text-sm text-white w-full min-w-0 truncate transition">
                                <button type="button"
                                        @click="$refs.seatInput.focus(); $refs.seatInput.select()"
                                        title="Rename {{ $isTeamMode ? 'team' : 'player' }}"
                                        class="text-slate-500 hover:text-signal transition shrink-0 cursor-pointer">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/>
                                    </svg>
                                </button>
                            </div>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            @if($isTeamMode)
                                @php $mCount = (int) ($memberCountByTeam[$player->id] ?? 0); @endphp
                                <span class="fx-badge !text-[10px] !py-0.5 !px-1.5 border {{ $mCount > 0 ? 'bg-safe/10 text-safe border-safe/30' : 'bg-surface text-slate-400 border-white/10' }}">
                                    {{ $mCount }} {{ \Illuminate\Support\Str::plural('mbr', $mCount) }}
                                </span>
                            @else
                                <span class="fx-badge !text-[10px] !py-0.5 !px-1.5 border {{ $player->isGmCreated() ? 'bg-surface text-slate-400 border-white/10' : ($player->isConnected() ? 'bg-safe/10 text-safe border-safe/30' : 'bg-surface text-slate-500 border-white/10') }}">
                                    {{ $player->isGmCreated() ? 'GM' : ($player->isConnected() ? 'Joined' : 'Wait') }}
                                </span>
                            @endif
                            <button wire:click="removePlayer('{{ $player->id }}')"
                                    title="Remove {{ $isTeamMode ? 'team' : 'player' }}"
                                    class="text-slate-600 hover:text-friction transition cursor-pointer">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                                </svg>
                            </button>
                        </div>
                    </div>
                @empty
                    <div class="py-6 px-4 border border-dashed border-white/15 rounded-lg text-center bg-canvas/50">
                        <p class="text-xs font-bold uppercase tracking-wider text-slate-300">No {{ $isTeamMode ? 'teams' : 'players' }} yet</p>
                        <p class="text-sm text-slate-400 mt-1.5">Add manually or share the join code below</p>
                    </div>
                @endforelse
            </div>

            @if($isTeamMode)
                <!-- Compact Add Team Bar -->
                <div class="flex gap-1.5">
                    <input type="text"
                           wire:model="newPlayerName"
                           wire:keydown.enter="addPlayer"
                           placeholder="Add team name..."
                           class="fx-input flex-1 !py-2 text-sm">

                    <button type="button"
                            wire:click="openColorModal"
                            title="Pick team color"
                            class="w-9 h-9 shrink-0 rounded-md border border-white/25 hover:border-white/55 p-1 bg-canvas transition cursor-pointer">
                        <span class="block w-full h-full rounded-sm" style="background-color: {{ $newPlayerColor }}"></span>
                    </button>

                    <button type="button" wire:click="addPlayer" class="fx-btn fx-btn-primary !py-2 !px-3 shrink-0">
                        + Team
                    </button>
                </div>

                <!-- Players Section (GM-added + Phone-joined) -->
                <div class="pt-3 border-t border-white/10 space-y-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <span class="fx-kicker">Players</span>
                        <span class="fx-tabular text-[11px] font-bold text-slate-400">{{ $activeTeamMembers->count() }} {{ \Illuminate\Support\Str::plural('player', $activeTeamMembers->count()) }}</span>
                    </div>

                    @if($activeTeamMembers->isEmpty())
                        <p class="text-xs text-slate-400 bg-canvas/40 border border-dashed border-white/10 rounded-md px-3 py-2 text-center">
                            Add players below or have them join with the code to assign or randomize teams.
                        </p>
                    @else
                        <div class="space-y-1.5 max-h-[185px] overflow-y-auto pr-1 custom-scrollbar">
                            @foreach($activeTeamMembers as $member)
                                <div wire:key="member-row-{{ $member->id }}" class="bg-canvas/60 border border-white/10 rounded-md px-2.5 py-1.5 flex items-center justify-between gap-2">
                                    <div class="flex items-center gap-1.5 min-w-0 flex-1" x-data>
                                        @if($member->isConnected())
                                            <span class="w-1.5 h-1.5 rounded-full shrink-0 bg-safe" title="Connected on device"></span>
                                        @elseif($member->session_token === null)
                                            <span class="fx-tabular text-[9px] font-bold uppercase px-1 py-0.5 rounded bg-surface text-slate-400 border border-white/10 shrink-0" title="GM-controlled (or claimable on a device)">GM</span>
                                        @else
                                            <span class="w-1.5 h-1.5 rounded-full shrink-0 bg-slate-500" title="Disconnected"></span>
                                        @endif
                                        <input type="text"
                                               x-ref="memberInput"
                                               value="{{ $member->name }}"
                                               @change="$wire.renameMember('{{ $member->id }}', $event.target.value)"
                                               @keydown.enter.prevent="$event.target.blur()"
                                               title="Click to rename player"
                                               class="bg-transparent border-0 border-b border-transparent hover:border-white/25 focus:border-signal p-0 pb-0.5 focus:ring-0 focus:outline-none text-xs font-semibold text-white w-full min-w-0 truncate transition">
                                        <button type="button"
                                                @click="$refs.memberInput.focus(); $refs.memberInput.select()"
                                                title="Rename player"
                                                class="text-slate-500 hover:text-signal transition shrink-0 cursor-pointer">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/>
                                            </svg>
                                        </button>
                                    </div>
                                    <div class="w-28 shrink-0">
                                        <x-fx-select
                                            :options="$teamAssignOptions"
                                            :value="$member->player_id"
                                            placeholder="Assign..."
                                            :compact="true"
                                            :min-menu-width="150"
                                            trigger-class="bg-surface border border-white/15 text-slate-200 hover:border-white/30"
                                            on-select="$wire.assignMemberToTeam('{{ $member->id }}', value)"
                                        />
                                    </div>
                                    <button type="button"
                                            wire:click="removeMember('{{ $member->id }}')"
                                            title="Remove player"
                                            class="text-slate-600 hover:text-friction transition cursor-pointer shrink-0">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                                        </svg>
                                    </button>
                                </div>
                            @endforeach
                        </div>
                    @endif

                    <!-- Compact Add Player Bar -->
                    <div class="flex gap-1.5">
                        <input type="text"
                               wire:model="newMemberName"
                               wire:keydown.enter="addMember"
                               placeholder="Add player name..."
                               class="fx-input flex-1 !py-2 text-sm">
                        <button type="button" wire:click="addMember" class="fx-btn fx-btn-ghost !py-2 !px-3 shrink-0 border-signal/40 text-signal hover:text-white">
                            + Player
                        </button>
                    </div>
                </div>
            @else
                <div class="pt-3 border-t border-white/10 space-y-2">
                    <div class="flex gap-2">
                        <input type="text"
                               wire:model="newPlayerName"
                               wire:keydown.enter="addPlayer"
                               placeholder="Add player name..."
                               class="fx-input flex-1">

                        <button type="button"
                                wire:click="openColorModal"
                                title="Pick player color"
                                class="w-10 h-10 shrink-0 rounded-md border border-white/25 hover:border-white/55 p-1 bg-canvas transition cursor-pointer">
                            <span class="block w-full h-full rounded-sm" style="background-color: {{ $newPlayerColor }}"></span>
                        </button>
                    </div>
                    <button wire:click="addPlayer" class="fx-btn fx-btn-primary w-full">
                        + Add Player
                    </button>
                </div>
            @endif

            <!-- Docked Lobby Join & QR Card -->
            @if($game->join_code)
                <div class="mt-auto pt-4 border-t border-white/10"
                     x-data="{
                         copied: false,
                         copyError: false,
                         timer: null,
                         async copyLink(text) {
                             clearTimeout(this.timer);
                             this.copyError = false;
                             let ok = false;
                             if (window.isSecureContext && navigator.clipboard && navigator.clipboard.writeText) {
                                 try {
                                     await navigator.clipboard.writeText(text);
                                     ok = true;
                                 } catch (e) {
                                     ok = false;
                                 }
                             }
                             if (!ok) {
                                 try {
                                     const ta = document.createElement('textarea');
                                     ta.value = text;
                                     ta.setAttribute('readonly', '');
                                     ta.style.position = 'fixed';
                                     ta.style.top = '0';
                                     ta.style.left = '-9999px';
                                     ta.style.opacity = '0';
                                     document.body.appendChild(ta);
                                     ta.focus();
                                     ta.select();
                                     ta.setSelectionRange(0, text.length);
                                     ok = document.execCommand('copy');
                                     document.body.removeChild(ta);
                                 } catch (e) {
                                     ok = false;
                                 }
                             }
                             if (ok) {
                                 this.copied = true;
                                 this.timer = setTimeout(() => this.copied = false, 1800);
                             } else {
                                 this.copyError = true;
                                 this.timer = setTimeout(() => this.copyError = false, 2400);
                             }
                         }
                     }">
                    <div class="fx-subcard p-3 space-y-2">
                        <div class="flex items-center justify-between gap-2">
                            <div>
                                <p class="fx-kicker">Player Join Code</p>
                                <p class="fx-tabular text-xl font-extrabold tracking-[0.14em] text-white leading-none mt-1">{{ $game->join_code }}</p>
                            </div>
                            <button type="button"
                                    data-join-url="{{ $fullJoinUrl }}"
                                    @click="copyLink($el.dataset.joinUrl)"
                                    class="fx-btn fx-btn-ghost !py-1.5 !px-3 text-signal hover:text-white shrink-0">
                                <span x-show="!copied && !copyError">Copy Link</span>
                                <span x-show="copied" x-cloak class="text-safe">Copied!</span>
                                <span x-show="copyError" x-cloak class="text-friction">Failed</span>
                            </button>
                        </div>
                        <p class="fx-tabular text-xs text-slate-300 break-all select-all pt-2 border-t border-white/10 leading-snug">{{ $fullJoinUrl }}</p>
                    </div>
                </div>
            @endif
            </section>
        </div>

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
            @php
                $totalTopicsCount = $topics->count();
                $excludedTopics = $topics->filter(fn ($t) => in_array($t->id, $excludedTopicIds, true))->values();
                $includedTopics = $topics->reject(fn ($t) => in_array($t->id, $excludedTopicIds, true))->values();
                $hasTopicFilter = $excludedTopics->isNotEmpty();

                if (!$hasTopicFilter) {
                    $topicTriggerLabel = 'All Topics (' . $totalTopicsCount . ')';
                } elseif ($includedTopics->isEmpty()) {
                    $topicTriggerLabel = 'No Topics Selected';
                } elseif ($includedTopics->count() <= $excludedTopics->count()) {
                    $topicTriggerLabel = $includedTopics->count() === 1
                        ? 'Only ' . $includedTopics->first()->name
                        : $includedTopics->count() . ' Topics Included';
                } else {
                    $topicTriggerLabel = 'All Except ' . $excludedTopics->count();
                }
            @endphp
            <div class="space-y-2">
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
                    <div class="sm:col-span-5 relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
                        <button type="button"
                                @click="open = !open"
                                class="fx-input flex items-center justify-between gap-2 text-left cursor-pointer {{ $hasTopicFilter ? 'border-signal/60 text-white' : 'text-slate-200' }}">
                            <span class="truncate text-sm font-medium">{{ $topicTriggerLabel }}</span>
                            <svg class="w-4 h-4 text-slate-400 shrink-0 transition-transform duration-150" :class="open ? 'rotate-180 text-signal' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                            </svg>
                        </button>

                        <!-- Multi-Select Topic Tag Popover -->
                        <div x-show="open"
                             x-cloak
                             x-transition:enter="transition ease-out duration-120"
                             x-transition:enter-start="opacity-0 -translate-y-1"
                             x-transition:enter-end="opacity-100 translate-y-0"
                             class="absolute right-0 mt-1.5 w-[21rem] max-w-[90vw] z-50 fx-card bg-surface border-white/20 shadow-2xl p-3.5 space-y-3">
                            <div class="flex items-center justify-between gap-2 pb-2 border-b border-white/10">
                                <div>
                                    <span class="fx-kicker">Topic Tags</span>
                                    <span class="block text-[11px] text-slate-400 mt-0.5">{{ $includedTopics->count() }} of {{ $totalTopicsCount }} active for lineup &amp; randomize</span>
                                </div>
                                <div class="flex items-center gap-1.5 shrink-0">
                                    <button type="button"
                                            wire:click="selectAllTopics"
                                            class="px-2 py-1 rounded text-[10px] fx-tabular font-bold uppercase tracking-wider bg-canvas border border-white/15 text-slate-200 hover:border-signal hover:text-signal transition cursor-pointer">
                                        All
                                    </button>
                                    <button type="button"
                                            wire:click="clearAllTopics"
                                            class="px-2 py-1 rounded text-[10px] fx-tabular font-bold uppercase tracking-wider bg-canvas border border-white/15 text-slate-400 hover:border-friction hover:text-friction transition cursor-pointer">
                                        None
                                    </button>
                                </div>
                            </div>

                            @if($topics->isEmpty())
                                <p class="text-xs text-slate-400 text-center py-2">No topic groups yet.</p>
                            @else
                                <div class="flex flex-wrap gap-1.5 max-h-56 overflow-y-auto pr-1 custom-scrollbar">
                                    @foreach($topics as $topic)
                                        @php $isIncluded = !in_array($topic->id, $excludedTopicIds, true); @endphp
                                        <button type="button"
                                                wire:key="topic-tag-{{ $topic->id }}"
                                                wire:click="toggleTopicTag('{{ $topic->id }}')"
                                                class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-md text-xs font-semibold border transition cursor-pointer {{ $isIncluded ? 'bg-signal/15 border-signal/55 text-white hover:bg-signal/25' : 'bg-canvas/70 border-white/10 text-slate-500 line-through hover:border-white/30 hover:text-slate-300' }}">
                                            @if($isIncluded)
                                                <svg class="w-3 h-3 text-signal shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/>
                                                </svg>
                                            @endif
                                            <span>{{ $topic->name }}</span>
                                        </button>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>
                </div>

                @if($hasTopicFilter)
                    <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
                        @if($includedTopics->isEmpty())
                            <span class="fx-tabular font-bold uppercase text-friction">No topics selected</span>
                        @elseif($includedTopics->count() <= $excludedTopics->count())
                            <span class="fx-tabular font-bold uppercase text-slate-400">Showing:</span>
                            @foreach($includedTopics as $t)
                                <button type="button"
                                        wire:click="toggleTopicTag('{{ $t->id }}')"
                                        title="Click to remove {{ $t->name }}"
                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-signal/15 border border-signal/40 text-signal font-semibold hover:bg-signal/25 transition cursor-pointer">
                                    <span>{{ $t->name }}</span>
                                    <span class="opacity-70">&times;</span>
                                </button>
                            @endforeach
                        @else
                            <span class="fx-tabular font-bold uppercase text-slate-400">Excluding:</span>
                            @foreach($excludedTopics as $t)
                                <button type="button"
                                        wire:click="toggleTopicTag('{{ $t->id }}')"
                                        title="Click to re-include {{ $t->name }}"
                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-friction/15 border border-friction/40 text-friction font-semibold hover:bg-friction/25 transition cursor-pointer">
                                    <span>{{ $t->name }}</span>
                                    <span class="opacity-70">&times;</span>
                                </button>
                            @endforeach
                        @endif
                        <button type="button"
                                wire:click="selectAllTopics"
                                class="ml-auto text-[11px] fx-tabular font-bold uppercase text-slate-400 hover:text-white transition cursor-pointer">
                            Reset
                        </button>
                    </div>
                @endif
            </div>

            <!-- Rounds List (fills exact available column height down to Lineup Progress on desktop) -->
            <div class="relative flex-1 min-h-[260px]">
                <div class="space-y-2.5 max-lg:max-h-[540px] lg:absolute lg:inset-0 overflow-y-auto pr-1 custom-scrollbar">
                @if($effectiveTotalRounds === 0)
                    <div class="h-full min-h-[240px] border border-dashed border-white/15 rounded-lg flex flex-col items-center justify-center text-center p-8 bg-canvas/40">
                        <p class="fx-display text-2xl sm:text-3xl text-white leading-none mb-2">No Active Rounds Yet</p>
                        <p class="text-sm sm:text-base text-slate-300 max-w-md leading-relaxed">
                            @if($isTeamMode)
                                Add at least one team on the left to generate rounds ({{ $roundsPerPlayer }} {{ \Illuminate\Support\Str::plural('round', $roundsPerPlayer) }} per team).
                            @else
                                Add at least one player on the left to generate rounds ({{ $roundsPerPlayer }} {{ \Illuminate\Support\Str::plural('round', $roundsPerPlayer) }} per player).
                            @endif
                        </p>
                    </div>
                @else
                    @for($i = 1; $i <= $effectiveTotalRounds; $i++)
                        @php
                            $selectedCategoryId = $roundCategories[$i] ?? null;
                            $availableCategories = $categories->filter(function($cat) use ($roundCategories, $i, $selectedCategoryId) {
                                if ($cat->id === $selectedCategoryId) return true;
                                return !in_array($cat->id, array_values($roundCategories));
                            });
                            $roundCategoryOptions = array_merge(
                                [['value' => '', 'label' => 'Select category...']],
                                $availableCategories->map(fn($c) => ['value' => $c->id, 'label' => $c->title])->values()->all(),
                                [['value' => '__new__', 'label' => '+ Create New Category', 'tone' => 'action']]
                            );
                        @endphp

                        <div wire:key="round-slot-{{ $i }}" class="grid grid-cols-[2.5rem_1fr_2.5rem] gap-2 items-center">
                            <div class="h-10 rounded-md flex items-center justify-center fx-tabular text-xs font-bold border {{ $selectedCategoryId ? 'bg-safe/10 border-safe/35 text-safe' : 'bg-canvas border-white/12 text-slate-400' }}">
                                {{ str_pad((string) $i, 2, '0', STR_PAD_LEFT) }}
                            </div>

                            <div class="min-w-0">
                                <x-fx-select
                                    :options="$roundCategoryOptions"
                                    :value="$selectedCategoryId"
                                    placeholder="Select category..."
                                    :searchable="true"
                                    :min-menu-width="280"
                                    trigger-class="!py-2.5 text-sm {{ $selectedCategoryId ? 'border-white/20 text-white' : 'border-dashed border-white/18 text-slate-400' }}"
                                    on-select="$wire.setRoundCategory({{ $i }}, value)"
                                />
                            </div>

                            <button wire:click="randomCategory({{ $i }})"
                                    title="Pick random category"
                                    class="h-10 w-10 fx-btn fx-btn-ghost !p-0">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <rect x="3" y="3" width="18" height="18" rx="3"/>
                                    <circle cx="8.5" cy="8.5" r="1.2" fill="currentColor"/>
                                    <circle cx="15.5" cy="15.5" r="1.2" fill="currentColor"/>
                                </svg>
                            </button>
                        </div>
                    @endfor

                    @if($effectiveTotalRounds < 6)
                        <div class="mt-3 px-3.5 py-2.5 rounded-lg border border-dashed border-white/12 bg-canvas/35 text-xs text-slate-400 flex items-center justify-between gap-2">
                            @if($gameMode === 'blind')
                                <span>Blind mode uses fixed <strong class="text-slate-200">{{ $effectiveTotalRounds }} total {{ $effectiveTotalRounds === 1 ? 'round' : 'rounds' }}</strong> regardless of player count.</span>
                            @elseif($isTeamMode)
                                <span>Each additional team adds <strong class="text-slate-200">{{ $roundsPerPlayer }} more {{ $roundsPerPlayer === 1 ? 'round' : 'rounds' }}</strong> to the lineup.</span>
                            @else
                                <span>Each additional player adds <strong class="text-slate-200">{{ $roundsPerPlayer }} more {{ $roundsPerPlayer === 1 ? 'round' : 'rounds' }}</strong> to the lineup.</span>
                            @endif
                            <span class="fx-tabular text-slate-500 shrink-0">{{ $totalCategories }} in library</span>
                        </div>
                    @endif
                @endif
                </div>
            </div>

            <!-- Lineup Progress Strip -->
            <div class="pt-3.5 border-t border-white/10 space-y-2 shrink-0">
                <div class="flex items-center justify-between text-xs">
                    <span class="fx-kicker">Lineup Progress</span>
                    <span class="fx-tabular font-bold {{ $effectiveTotalRounds > 0 && $assignedRoundsCount >= $effectiveTotalRounds ? 'text-safe' : 'text-slate-300' }}">
                        {{ $assignedRoundsCount }} / {{ $effectiveTotalRounds }} Assigned
                    </span>
                </div>
                <div class="h-1.5 w-full rounded-full bg-canvas overflow-hidden border border-white/[0.06]">
                    <div class="h-full transition-all duration-300 {{ $roundsProgressPct >= 100 ? 'bg-safe' : 'bg-signal' }}"
                         style="width: {{ $roundsProgressPct }}%"></div>
                </div>
            </div>
        </section>

        <!-- Column 3: Match Rules & Readiness -->
        <section class="lg:col-span-3 fx-card p-4 flex flex-col gap-3">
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

            <!-- Game Mode Selector -->
            <div class="space-y-1.5">
                <div class="grid grid-cols-3 gap-1.5 bg-canvas p-1 rounded-lg border border-white/12">
                    @foreach([
                        'classic' => 'Classic',
                        'blind' => 'Blind',
                        'team' => 'Team',
                    ] as $modeKey => $modeLabel)
                        <button type="button"
                                wire:click="setGameMode('{{ $modeKey }}')"
                                class="py-1.5 px-2 rounded-md text-xs fx-tabular font-bold uppercase tracking-wider transition cursor-pointer {{ $gameMode === $modeKey ? 'bg-signal text-canvas' : 'text-slate-300 hover:text-white hover:bg-surface-elev' }}">
                            {{ $modeLabel }}
                        </button>
                    @endforeach
                </div>
                <p class="text-[11px] text-slate-400 leading-snug px-0.5">
                    @if($gameMode === 'blind')
                        Simultaneous blind answers · Duplicates allowed
                    @elseif($gameMode === 'team')
                        Huddle voting, 1-device captain, or host-run · <a href="{{ route('rules') }}" target="_blank" class="text-signal hover:underline">How it works</a>
                    @else
                        Sequential turns · Unique answers only
                    @endif
                </p>
            </div>

            <!-- Featured Match Length Control -->
            <div class="rounded-lg bg-signal/[0.07] border border-signal/40 p-3 space-y-2">
                @if($gameMode === 'blind')
                    <div class="flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <p class="fx-kicker text-signal">Game Length</p>
                            <p class="text-base font-bold text-white leading-tight mt-0.5">Total Rounds</p>
                        </div>
                        <div class="flex items-center gap-1.5 shrink-0">
                            <button type="button"
                                    wire:click="adjustSetting('totalRoundsSetting', -1)"
                                    class="fx-stepper-btn"
                                    aria-label="Decrease Total Rounds">&minus;</button>
                            <input type="number"
                                   wire:model.live="totalRoundsSetting"
                                   class="fx-no-spin bg-transparent border-0 p-0 fx-tabular text-2xl font-extrabold text-white text-center focus:ring-0 focus:outline-none w-10">
                            <button type="button"
                                    wire:click="adjustSetting('totalRoundsSetting', 1)"
                                    class="fx-stepper-btn"
                                    aria-label="Increase Total Rounds">+</button>
                        </div>
                    </div>
                    <div class="pt-1.5 border-t border-signal/20 flex items-center justify-between text-xs sm:text-sm">
                        <span class="fx-tabular text-slate-300">All players answer each round</span>
                        <span class="fx-tabular font-bold text-signal">{{ $effectiveTotalRounds }} {{ \Illuminate\Support\Str::plural('Round', $effectiveTotalRounds) }}</span>
                    </div>
                @else
                    <div class="flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <p class="fx-kicker text-signal">Game Length</p>
                            <p class="text-base font-bold text-white leading-tight mt-0.5">Rounds / {{ $gameMode === 'team' ? 'Team' : 'Player' }}</p>
                        </div>
                        <div class="flex items-center gap-1.5 shrink-0">
                            <button type="button"
                                    wire:click="adjustSetting('roundsPerPlayer', -1)"
                                    class="fx-stepper-btn"
                                    aria-label="Decrease Rounds per {{ $gameMode === 'team' ? 'Team' : 'Player' }}">&minus;</button>
                            <input type="number"
                                   wire:model.live="roundsPerPlayer"
                                   class="fx-no-spin bg-transparent border-0 p-0 fx-tabular text-2xl font-extrabold text-white text-center focus:ring-0 focus:outline-none w-10">
                            <button type="button"
                                    wire:click="adjustSetting('roundsPerPlayer', 1)"
                                    class="fx-stepper-btn"
                                    aria-label="Increase Rounds per {{ $gameMode === 'team' ? 'Team' : 'Player' }}">+</button>
                        </div>
                    </div>
                    <div class="pt-1.5 border-t border-signal/20 flex items-center justify-between text-xs sm:text-sm">
                        <span class="fx-tabular text-slate-300">
                            {{ $activePlayers->count() }} {{ \Illuminate\Support\Str::plural($gameMode === 'team' ? 'team' : 'player', $activePlayers->count()) }} &times; {{ $roundsPerPlayer }}
                        </span>
                        <span class="fx-tabular font-bold text-signal">
                            {{ $effectiveTotalRounds }} {{ \Illuminate\Support\Str::plural('Total Round', $effectiveTotalRounds) }}
                        </span>
                    </div>
                @endif
            </div>

            <!-- Top Answers + Live Friction Split -->
            <div class="fx-subcard p-3 space-y-2">
                <div class="flex items-center justify-between gap-3">
                    <span class="text-sm font-bold text-white leading-tight">Top Answers</span>
                    <div class="flex items-center gap-1.5 shrink-0">
                        <button type="button"
                                wire:click="adjustSetting('topAnswersCount', -1)"
                                class="fx-stepper-btn"
                                aria-label="Decrease Top Answers">&minus;</button>
                        <input type="number"
                               wire:model.live="topAnswersCount"
                               class="fx-no-spin bg-transparent border-0 p-0 fx-tabular text-xl font-extrabold text-safe text-center focus:ring-0 focus:outline-none w-9">
                        <button type="button"
                                wire:click="adjustSetting('topAnswersCount', 1)"
                                class="fx-stepper-btn"
                                aria-label="Increase Top Answers">+</button>
                    </div>
                </div>
                <div class="pt-1.5 border-t border-white/10 flex items-center justify-between gap-2 fx-tabular text-xs font-semibold">
                    <span class="text-safe whitespace-nowrap">#1–#{{ $topAnswersCount }} Safe</span>
                    <span class="text-friction whitespace-nowrap">#{{ $topAnswersCount + 1 }}–#{{ $maxAnswersPerCategory }} Friction</span>
                </div>
            </div>

            @php
                $scoringTiles = [
                    ['prop' => 'frictionPenalty', 'label' => 'Friction Penalty', 'color' => 'text-friction', 'step' => 1],
                    ['prop' => 'notOnListPenalty', 'label' => 'Off-List Penalty', 'color' => 'text-friction', 'step' => 1],
                    ['prop' => 'doubleMultiplier', 'label' => 'Double Mult', 'color' => 'text-gold', 'step' => 1],
                    ['prop' => 'doublesPerPlayer', 'label' => $gameMode === 'team' ? 'Doubles / Team' : 'Doubles / Player', 'color' => 'text-gold', 'step' => 1],
                ];
            @endphp

            <div class="grid grid-cols-2 gap-2">
                @foreach($scoringTiles as $tile)
                    <div class="fx-subcard p-2.5 flex flex-col gap-1.5">
                        <span class="text-xs font-semibold text-slate-300">{{ $tile['label'] }}</span>
                        <div class="flex items-center justify-between gap-1.5">
                            <button type="button"
                                    wire:click="adjustSetting('{{ $tile['prop'] }}', -{{ $tile['step'] }})"
                                    class="fx-stepper-btn shrink-0"
                                    aria-label="Decrease {{ $tile['label'] }}">&minus;</button>
                            <input type="number"
                                   wire:model.live="{{ $tile['prop'] }}"
                                   class="fx-no-spin bg-transparent border-0 p-0 fx-tabular text-xl font-extrabold text-center {{ $tile['color'] }} focus:ring-0 focus:outline-none w-full min-w-0">
                            <button type="button"
                                    wire:click="adjustSetting('{{ $tile['prop'] }}', {{ $tile['step'] }})"
                                    class="fx-stepper-btn shrink-0"
                                    aria-label="Increase {{ $tile['label'] }}">+</button>
                        </div>
                    </div>
                @endforeach
            </div>

            <!-- Customizable Turn Timers -->
            <div class="pt-2 border-t border-white/10 space-y-2">
                <div class="flex items-center justify-between gap-2">
                    <span class="fx-kicker">{{ $gameMode === 'blind' ? 'Round Timer' : 'Turn Timers' }}</span>
                    <span class="fx-tabular text-[11px] text-slate-400">0 = Off · Timeout {{ $notOnListPenalty }}</span>
                </div>
                @if($gameMode === 'blind')
                    <div class="fx-subcard p-2.5 flex items-center justify-between gap-3">
                        <span class="text-xs font-semibold text-slate-300">All Players</span>
                        <div class="flex items-center gap-1.5">
                            <button type="button"
                                    wire:click="adjustSetting('thinkingTime', -5)"
                                    class="fx-stepper-btn shrink-0"
                                    aria-label="Decrease Round Timer">&minus;</button>
                            <span class="fx-tabular text-lg font-extrabold text-center {{ $thinkingTime > 0 ? 'text-gold' : 'text-slate-400' }} w-12">
                                {{ $thinkingTime > 0 ? $thinkingTime . 's' : 'Off' }}
                            </span>
                            <button type="button"
                                    wire:click="adjustSetting('thinkingTime', 5)"
                                    class="fx-stepper-btn shrink-0"
                                    aria-label="Increase Round Timer">+</button>
                        </div>
                    </div>
                @else
                    <div class="grid grid-cols-2 gap-2">
                        <div class="fx-subcard p-2.5 flex flex-col gap-1.5">
                            <span class="text-xs font-semibold text-slate-300">First {{ $gameMode === 'team' ? 'Team' : 'Player' }}</span>
                            <div class="flex items-center justify-between gap-1.5">
                                <button type="button"
                                        wire:click="adjustSetting('thinkingTime', -5)"
                                        class="fx-stepper-btn shrink-0"
                                        aria-label="Decrease First Timer">&minus;</button>
                                <span class="fx-tabular text-lg font-extrabold text-center {{ $thinkingTime > 0 ? 'text-gold' : 'text-slate-400' }} flex-1">
                                    {{ $thinkingTime > 0 ? $thinkingTime . 's' : 'Off' }}
                                </span>
                                <button type="button"
                                        wire:click="adjustSetting('thinkingTime', 5)"
                                        class="fx-stepper-btn shrink-0"
                                        aria-label="Increase First Timer">+</button>
                            </div>
                        </div>
                        <div class="fx-subcard p-2.5 flex flex-col gap-1.5">
                            <span class="text-xs font-semibold text-slate-300">Next {{ $gameMode === 'team' ? 'Teams' : 'Players' }}</span>
                            <div class="flex items-center justify-between gap-1.5">
                                <button type="button"
                                        wire:click="adjustSetting('turnTime', -5)"
                                        class="fx-stepper-btn shrink-0"
                                        aria-label="Decrease Next Timer">&minus;</button>
                                <span class="fx-tabular text-lg font-extrabold text-center {{ $turnTime > 0 ? 'text-signal' : 'text-slate-400' }} flex-1">
                                    {{ $turnTime > 0 ? $turnTime . 's' : 'Off' }}
                                </span>
                                <button type="button"
                                        wire:click="adjustSetting('turnTime', 5)"
                                        class="fx-stepper-btn shrink-0"
                                        aria-label="Increase Next Timer">+</button>
                            </div>
                        </div>
                    </div>
                @endif
            </div>

            <!-- Docked Match Readiness Checklist -->
            <div class="mt-auto pt-2 border-t border-white/10 space-y-1.5">
                <p class="fx-kicker">Launch Checklist</p>
                <div class="space-y-1.5 text-xs">
                    <div class="flex items-center justify-between gap-2 fx-subcard px-3 py-1.5">
                        <span class="flex items-center gap-2 {{ $activePlayers->count() > 0 ? 'text-white' : 'text-slate-400' }}">
                            <span class="w-4 h-4 rounded-full flex items-center justify-center text-[10px] font-bold {{ $activePlayers->count() > 0 ? 'bg-safe/20 text-safe' : 'bg-surface border border-white/15 text-slate-500' }}">
                                {{ $activePlayers->count() > 0 ? '✓' : '1' }}
                            </span>
                            {{ $gameMode === 'team' ? 'Teams configured' : 'Players in lobby' }}
                        </span>
                        <span class="fx-tabular font-bold {{ $activePlayers->count() > 0 ? 'text-safe' : 'text-slate-500' }}">{{ $activePlayers->count() }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-2 fx-subcard px-3 py-1.5">
                        <span class="flex items-center gap-2 {{ $effectiveTotalRounds > 0 && $assignedRoundsCount >= $effectiveTotalRounds ? 'text-white' : 'text-slate-400' }}">
                            <span class="w-4 h-4 rounded-full flex items-center justify-center text-[10px] font-bold {{ $effectiveTotalRounds > 0 && $assignedRoundsCount >= $effectiveTotalRounds ? 'bg-safe/20 text-safe' : 'bg-surface border border-white/15 text-slate-500' }}">
                                {{ $effectiveTotalRounds > 0 && $assignedRoundsCount >= $effectiveTotalRounds ? '✓' : '2' }}
                            </span>
                            Categories assigned
                        </span>
                        <span class="fx-tabular font-bold {{ $effectiveTotalRounds > 0 && $assignedRoundsCount >= $effectiveTotalRounds ? 'text-safe' : 'text-slate-500' }}">{{ $assignedRoundsCount }}/{{ $effectiveTotalRounds }}</span>
                    </div>
                </div>
            </div>
        </section>
    </div>

    <!-- Game-Themed 1-Click Color Picker Dialog -->
    @if($showColorModal)
        <div class="fixed inset-0 z-[110] flex items-center justify-center p-4"
             role="dialog"
             aria-modal="true"
             aria-label="Choose player color"
             x-data
             @keydown.escape.window="$wire.closeColorModal()">
            <div class="fixed inset-0 bg-black/80" wire:click="closeColorModal"></div>
            <div class="relative fx-card w-full max-w-xs overflow-hidden">
                <div class="px-4 py-3 border-b border-white/10 bg-surface-elev flex items-center justify-between">
                    <div>
                        <p class="fx-kicker !text-[9px]">{{ $colorTargetPlayerId ? 'Update Roster Color' : 'New Player' }}</p>
                        <h3 class="fx-display text-lg text-white leading-none mt-0.5">Player Color</h3>
                    </div>
                    <button type="button" wire:click="closeColorModal" class="text-slate-400 hover:text-white text-xl leading-none cursor-pointer">&times;</button>
                </div>
                <div class="p-4">
                    <div class="grid grid-cols-4 gap-2.5">
                        @foreach(\App\Models\Player::COLOR_PALETTE as $hex => $label)
                            @php
                                $hexUpper = strtoupper($hex);
                                $isSelected = $hexUpper === $activeColorModalValue;
                                $isUsed = in_array($hexUpper, $usedPlayerColors, true) && !$isSelected;
                            @endphp
                            <button type="button"
                                    wire:click="selectColor('{{ $hex }}')"
                                    title="{{ $label }}{{ $isUsed ? ' (In use)' : '' }}"
                                    class="relative aspect-square rounded-md border transition cursor-pointer flex items-center justify-center hover:scale-105 {{ $isSelected ? 'border-white ring-2 ring-white ring-offset-2 ring-offset-[#141925]' : 'border-white/20 hover:border-white' }}"
                                    style="background-color: {{ $hex }}">
                                @if($isSelected)
                                    <span class="w-5 h-5 rounded-full bg-canvas/85 text-white flex items-center justify-center">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/>
                                        </svg>
                                    </span>
                                @elseif($isUsed)
                                    <span class="absolute bottom-1 right-1 w-2 h-2 rounded-full bg-canvas/90 ring-1 ring-white/70"></span>
                                @endif
                            </button>
                        @endforeach
                    </div>
                    <p class="text-[11px] text-slate-400 text-center mt-3">Click any color to save</p>
                </div>
            </div>
        </div>
    @endif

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
                            <label class="block fx-kicker mb-1">Category Title <span class="text-friction">*</span></label>
                            <input type="text" wire:model="categoryTitle" placeholder="e.g. Top 10 Highest-Grossing Games" class="fx-input">
                            @error('categoryTitle') <p class="text-friction text-xs mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div class="sm:col-span-5">
                            <label class="block fx-kicker mb-1">Topic Group</label>
                            @php
                                $modalTopicOptions = array_merge(
                                    [['value' => '', 'label' => 'No Topic Group']],
                                    $topics->map(fn($t) => ['value' => $t->id, 'label' => $t->name])->values()->all(),
                                    [['value' => '__new__', 'label' => '+ Create New Topic...', 'tone' => 'action']]
                                );
                            @endphp
                            <x-fx-select
                                :options="$modalTopicOptions"
                                :value="$categoryTopicId"
                                placeholder="No Topic Group"
                                on-select="$wire.set('categoryTopicId', value)"
                            />
                        </div>
                    </div>

                    <div class="grid sm:grid-cols-12 gap-3">
                        <div class="sm:col-span-7">
                            <label class="block fx-kicker mb-1">Source <span class="text-friction">*</span></label>
                            <input type="text" wire:model="categorySource" placeholder="e.g. Box Office Mojo, Netflix Top 10" class="fx-input">
                            @error('categorySource') <p class="text-friction text-xs mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div class="sm:col-span-5">
                            <label class="block fx-kicker mb-1">As Of <span class="text-friction">*</span></label>
                            <input type="text" wire:model="categoryAsOf" placeholder="e.g. Dec 2024, All-Time" class="fx-input">
                            @error('categoryAsOf') <p class="text-friction text-xs mt-1">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div>
                        <label class="block fx-kicker mb-1">Extra Info / Clarifications (optional)</label>
                        <input type="text" wire:model="categoryDescription" placeholder="Always shown to players — e.g. 'Excludes territories'" class="fx-input">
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

    @script
    <script>
        let active = true;
        const gameId = '{{ $game->id }}';
        const channel = new BroadcastChannel('friction-game-' + gameId);

        const cleanup = () => {
            if (!active) return;
            active = false;
            try { channel.close(); } catch (e) {}
            if (window.Echo) {
                try { window.Echo.leaveChannel('game.' + gameId); } catch (e) {}
            }
        };

        document.addEventListener('livewire:navigating', cleanup, { once: true });
        window.addEventListener('beforeunload', cleanup, { once: true });

        $wire.on('game-reset', () => {
            if (!active) return;
            channel.postMessage({ type: 'reset' });
        });

        $wire.on('game-state-updated', (payload) => {
            if (!active) return;
            const state = Array.isArray(payload)
                ? (payload[0]?.state || payload[0])
                : (payload?.state || payload);
            if (state) channel.postMessage(state);
        });

        channel.onmessage = (event) => {
            if (!active) return;
            if (event.data && event.data.type === 'request-state') {
                $wire.broadcastLobbyState();
            }
        };

        let echoAttempts = 0;
        function attachLobbyEcho() {
            if (!active) return;
            if (window.Echo) {
                window.Echo.channel('game.' + gameId)
                    .listen('.player.joined', () => {
                        if (!active) return;
                        $wire.$refresh().then(() => {
                            if (active) $wire.broadcastLobbyState();
                        });
                    })
                    .listen('.player.left', () => {
                        if (!active) return;
                        $wire.$refresh().then(() => {
                            if (active) $wire.broadcastLobbyState();
                        });
                    });
            } else if (echoAttempts < 50) {
                echoAttempts++;
                setTimeout(attachLobbyEcho, 100);
            }
        }
        attachLobbyEcho();
    </script>
    @endscript
</div>
