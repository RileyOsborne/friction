<?php

use App\Models\Category;
use App\Models\Answer;
use App\Models\Topic;
use Livewire\Volt\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

new #[Layout('components.layouts.app')] #[Title('Edit Category')] class extends Component {
    public Category $category;
    public string $title = '';
    public string $source = '';
    public string $asOf = '';
    public string $description = '';
    public ?string $topicId = null;
    public string $newTopicName = '';
    public array $answers = [];
    public array $answerStats = [];
    public array $answerAliases = [];
    public string $bulkAnswers = '';

    public function mount(Category $category): void
    {
        abort_unless($category->user_id === auth()->id(), 403);

        $this->category = $category;
        $this->title = $category->title;
        $this->source = $category->source ?? '';
        $this->asOf = $category->as_of ?? '';
        $this->description = $category->description ?? '';
        $this->topicId = $category->topic_id;

        // Initialize 15 answer slots
        for ($i = 1; $i <= 15; $i++) {
            $this->answers[$i] = '';
            $this->answerStats[$i] = '';
            $this->answerAliases[$i] = '';
        }

        // Fill in existing answers
        foreach ($category->answers as $answer) {
            $this->answers[$answer->position] = $answer->text;
            $this->answerStats[$answer->position] = $answer->stat ?? '';
            $this->answerAliases[$answer->position] = $answer->aliases ?? '';
        }
    }

    public function with(): array
    {
        return [
            'topics' => auth()->user()->topics()->orderBy('name')->get(),
        ];
    }

    public function parseBulkAnswers(): void
    {
        $lines = array_filter(array_map('trim', explode("\n", $this->bulkAnswers)));
        $position = 1;

        foreach ($lines as $line) {
            if ($position > 15) break;
            // Remove common list prefixes like "1.", "1)", "- ", etc.
            $clean = preg_replace('/^[\d]+[\.\)\-]\s*/', '', $line);
            $clean = preg_replace('/^[\-\*\•]\s*/', '', $clean);

            // Parse stat from format "Answer: stat" - uses last colon so "Avengers: Endgame: $2.8B" works
            if (preg_match('/^(.+)\s*[:]\s*([^:]+)$/', trim($clean), $matches)) {
                $this->answers[$position] = trim($matches[1]);
                $this->answerStats[$position] = trim($matches[2]);
            } else {
                $this->answers[$position] = trim($clean);
                $this->answerStats[$position] = '';
            }
            $position++;
        }

        $this->bulkAnswers = '';
    }

    public function moveAnswerUp(int $position): void
    {
        if ($position <= 1) return;

        $temp = $this->answers[$position - 1];
        $this->answers[$position - 1] = $this->answers[$position];
        $this->answers[$position] = $temp;

        $tempStat = $this->answerStats[$position - 1];
        $this->answerStats[$position - 1] = $this->answerStats[$position];
        $this->answerStats[$position] = $tempStat;

        $tempAlias = $this->answerAliases[$position - 1] ?? '';
        $this->answerAliases[$position - 1] = $this->answerAliases[$position] ?? '';
        $this->answerAliases[$position] = $tempAlias;
    }

    public function moveAnswerDown(int $position): void
    {
        if ($position >= 15) return;

        $temp = $this->answers[$position + 1];
        $this->answers[$position + 1] = $this->answers[$position];
        $this->answers[$position] = $temp;

        $tempStat = $this->answerStats[$position + 1];
        $this->answerStats[$position + 1] = $this->answerStats[$position];
        $this->answerStats[$position] = $tempStat;

        $tempAlias = $this->answerAliases[$position + 1] ?? '';
        $this->answerAliases[$position + 1] = $this->answerAliases[$position] ?? '';
        $this->answerAliases[$position] = $tempAlias;
    }

    public function save(): void
    {
        $this->validate([
            'title' => 'required|string|max:255',
            'source' => 'required|string|max:255',
            'asOf' => 'required|string|max:100',
            'description' => 'nullable|string',
            'answers.1' => 'required|string|max:255',
            'answers.2' => 'required|string|max:255',
            'answers.3' => 'required|string|max:255',
            'answers.4' => 'required|string|max:255',
            'answers.5' => 'required|string|max:255',
            'answers.6' => 'required|string|max:255',
            'answers.7' => 'required|string|max:255',
            'answers.8' => 'required|string|max:255',
            'answers.9' => 'required|string|max:255',
            'answers.10' => 'required|string|max:255',
            'answers.11' => 'required|string|max:255',
        ], [
            'source.required' => 'Please enter a ranking source (e.g. Box Office Mojo, USDA).',
            'asOf.required' => 'Please enter an "As Of" date or timeframe (e.g. Dec 2024, All-Time).',
            'answers.11.required' => 'At least 1 friction answer is required.',
            'answers.*.required' => 'Answers 1-10 are required for the Top 10.',
        ]);

        // Handle new topic creation
        $topicId = $this->topicId;
        if ($this->topicId === '__new__' && !empty($this->newTopicName)) {
            $topic = auth()->user()->topics()->create(['name' => trim($this->newTopicName)]);
            $topicId = $topic->id;
        } elseif ($this->topicId === '__new__') {
            $topicId = null;
        }

        $this->category->update([
            'title' => trim($this->title),
            'source' => trim($this->source),
            'as_of' => trim($this->asOf),
            'description' => trim($this->description) ?: null,
            'topic_id' => $topicId ?: null,
        ]);

        // Delete existing answers and recreate
        $this->category->answers()->delete();

        foreach ($this->answers as $position => $text) {
            if (!empty(trim($text))) {
                Answer::create([
                    'category_id' => $this->category->id,
                    'text' => trim($text),
                    'stat' => !empty(trim($this->answerStats[$position] ?? '')) ? trim($this->answerStats[$position]) : null,
                    'aliases' => !empty(trim($this->answerAliases[$position] ?? '')) ? trim($this->answerAliases[$position]) : null,
                    'position' => $position,
                ]);
            }
        }

        session()->flash('message', 'Category updated successfully!');
        $this->redirect(route('categories.index'), navigate: true);
    }
}; ?>

<div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8">
    <div class="mb-6 pb-4 border-b border-white/10">
        <a href="{{ route('categories.index') }}" class="fx-back-btn mb-3">
            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M15 19l-7-7 7-7"/>
            </svg>
            <span>Categories</span>
        </a>
        <h1 class="fx-display text-3xl text-white leading-none">Edit Category</h1>
    </div>

    <form wire:submit="save" class="space-y-5">
        <!-- Category Info -->
        <section class="fx-card p-5 space-y-4">
            <h2 class="fx-display text-lg text-white">Details</h2>

            <div class="grid sm:grid-cols-12 gap-4">
                <div class="sm:col-span-8">
                    <label class="block fx-kicker mb-1.5">Title <span class="text-friction">*</span></label>
                    <input type="text" wire:model="title" placeholder="Top 10 Countries By Population" class="fx-input">
                    @error('title') <p class="text-friction text-xs mt-1">{{ $message }}</p> @enderror
                </div>

                <div class="sm:col-span-4">
                    <label class="block fx-kicker mb-1.5">Topic</label>
                    @php
                        $editTopicOptions = array_merge(
                            [['value' => '', 'label' => 'No topic']],
                            $topics->map(fn($t) => ['value' => $t->id, 'label' => $t->name])->values()->all(),
                            [['value' => '__new__', 'label' => '+ Create new topic...', 'tone' => 'action']]
                        );
                    @endphp
                    <x-fx-select
                        :options="$editTopicOptions"
                        :value="$topicId"
                        placeholder="No topic"
                        on-select="$wire.set('topicId', value)"
                    />
                </div>
            </div>

            @if($topicId === '__new__')
                <div>
                    <label class="block fx-kicker mb-1.5">New Topic Name</label>
                    <input type="text" wire:model="newTopicName" placeholder="New topic name" class="fx-input">
                </div>
            @endif

            <div class="grid sm:grid-cols-12 gap-4">
                <div class="sm:col-span-8">
                    <label class="block fx-kicker mb-1.5">Source <span class="text-friction">*</span></label>
                    <input type="text" wire:model="source" placeholder="e.g. Box Office Mojo, Netflix Top 10, USDA" class="fx-input">
                    @error('source') <p class="text-friction text-xs mt-1">{{ $message }}</p> @enderror
                </div>
                <div class="sm:col-span-4">
                    <label class="block fx-kicker mb-1.5">As Of <span class="text-friction">*</span></label>
                    <input type="text" wire:model="asOf" placeholder="e.g. Dec 2024, 2026, All-Time" class="fx-input">
                    @error('asOf') <p class="text-friction text-xs mt-1">{{ $message }}</p> @enderror
                </div>
            </div>

            <div>
                <label class="block fx-kicker mb-1.5">Extra Info / Clarifications (optional)</label>
                <textarea wire:model="description" rows="2" placeholder="Always shown to players — e.g. 'Excludes territories' or 'Men's singles titles only'" class="fx-input resize-none"></textarea>
            </div>
        </section>

        <!-- Quick Import -->
        <section class="fx-card p-5 space-y-3">
            <div class="flex items-center justify-between gap-2">
                <div>
                    <h2 class="fx-display text-lg text-white">Quick Paste Import</h2>
                    <p class="text-xs text-slate-400">One item per line. Use "Answer: stat" format to include stats.</p>
                </div>
                <button type="button" wire:click="parseBulkAnswers" class="fx-btn fx-btn-primary">
                    Import List
                </button>
            </div>
            <textarea wire:model="bulkAnswers" rows="4" placeholder="1. China: 1.4 billion&#10;2. India: 1.4 billion&#10;3. United States: 334 million" class="fx-input text-xs fx-tabular resize-none"></textarea>
        </section>

        <!-- Top 10 Answers -->
        <section class="fx-card p-5 space-y-3">
            <div class="flex items-center justify-between">
                <h2 class="fx-display text-lg text-white">Top 10 Answers</h2>
                <span class="fx-kicker text-safe">+1 to +10 pts</span>
            </div>

            <div class="space-y-2">
                @for($i = 1; $i <= 10; $i++)
                    <div class="flex items-center gap-2">
                        <span class="w-7 text-right fx-tabular text-xs font-bold text-slate-500">#{{ $i }}</span>
                        <input type="text" wire:model="answers.{{ $i }}" placeholder="Answer {{ $i }}" class="fx-input flex-1 !py-1.5 text-sm">
                        <input type="text" wire:model="answerAliases.{{ $i }}" placeholder="Aliases (comma-separated)" class="fx-input hidden md:block w-44 lg:w-56 !py-1.5 text-xs">
                        <input type="text" wire:model="answerStats.{{ $i }}" placeholder="Stat" class="fx-input w-24 sm:w-32 !py-1.5 text-xs">
                        <span class="fx-tabular text-xs font-bold text-safe w-9 text-right hidden sm:inline">+{{ $i }}</span>
                        <div class="flex items-center gap-0.5">
                            <button type="button" wire:click="moveAnswerUp({{ $i }})"
                                    class="p-1.5 text-slate-500 hover:text-white hover:bg-surface-elev rounded transition {{ $i === 1 ? 'opacity-25 cursor-not-allowed' : 'cursor-pointer' }}"
                                    {{ $i === 1 ? 'disabled' : '' }}>
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7"/></svg>
                            </button>
                            <button type="button" wire:click="moveAnswerDown({{ $i }})"
                                    class="p-1.5 text-slate-500 hover:text-white hover:bg-surface-elev rounded transition cursor-pointer">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                        </div>
                    </div>
                    @error("answers.{$i}") <p class="text-friction text-xs pl-9">{{ $message }}</p> @enderror
                @endfor
            </div>
        </section>

        <!-- Friction Answers -->
        <section class="fx-card p-5 border-friction/30 space-y-3">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="fx-display text-lg text-friction">Friction Answers</h2>
                    <p class="text-xs text-slate-400">Deduct 5 points each. At least 1 required, up to 5.</p>
                </div>
                <span class="fx-kicker !text-friction">-5 pts each</span>
            </div>

            <div class="space-y-2">
                @for($i = 11; $i <= 15; $i++)
                    <div class="flex items-center gap-2">
                        <span class="w-7 text-right fx-tabular text-xs font-bold text-friction">#{{ $i }}</span>
                        <input type="text" wire:model="answers.{{ $i }}" placeholder="Friction {{ $i - 10 }}" class="fx-input flex-1 !py-1.5 text-sm border-friction/25">
                        <input type="text" wire:model="answerAliases.{{ $i }}" placeholder="Aliases (comma-separated)" class="fx-input hidden md:block w-44 lg:w-56 !py-1.5 text-xs">
                        <input type="text" wire:model="answerStats.{{ $i }}" placeholder="Stat" class="fx-input w-24 sm:w-32 !py-1.5 text-xs">
                        <span class="fx-tabular text-xs font-bold text-friction w-9 text-right hidden sm:inline">-5</span>
                        <div class="flex items-center gap-0.5">
                            <button type="button" wire:click="moveAnswerUp({{ $i }})"
                                    class="p-1.5 text-slate-500 hover:text-white hover:bg-surface-elev rounded transition cursor-pointer">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7"/></svg>
                            </button>
                            <button type="button" wire:click="moveAnswerDown({{ $i }})"
                                    class="p-1.5 text-slate-500 hover:text-white hover:bg-surface-elev rounded transition {{ $i === 15 ? 'opacity-25 cursor-not-allowed' : 'cursor-pointer' }}"
                                    {{ $i === 15 ? 'disabled' : '' }}>
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                        </div>
                    </div>
                @endfor
            </div>
        </section>

        <!-- Submit -->
        <div class="flex justify-end gap-2.5 pt-2">
            <a href="{{ route('categories.index') }}" class="fx-btn fx-btn-ghost">Cancel</a>
            <button type="submit" class="fx-btn fx-btn-primary">Save Changes</button>
        </div>
    </form>
</div>
