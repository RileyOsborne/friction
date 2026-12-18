<?php

use App\Models\Category;
use App\Models\Topic;
use App\Models\Answer;
use App\Support\CategoryPackManager;
use Livewire\Volt\Component;
use Livewire\WithPagination;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

new #[Layout('components.layouts.app')] #[Title('Categories')] class extends Component {
    use WithPagination;

    public string $search = '';
    public ?string $topicFilter = null;
    public int $perPage = 10;
    public string $sortBy = 'title';
    public string $sortDirection = 'asc';

    // Category Packs modal state
    public bool $showPacksModal = false;
    public ?string $confirmingRemovePackKey = null;
    public ?string $packFeedbackMessage = null;
    public ?string $packFeedbackError = null;

    // Confirmation modals
    public bool $showDeleteTopicModal = false;
    public ?string $topicToDelete = null;
    public ?string $topicToDeleteName = null;
    public bool $showDeleteCategoryModal = false;
    public ?string $categoryToDelete = null;
    public ?string $categoryToDeleteName = null;

    public function updatedPerPage(): void
    {
        $this->resetPage();
    }

    public function sort(string $column): void
    {
        if ($this->sortBy === $column) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortBy = $column;
            $this->sortDirection = 'asc';
        }
        $this->resetPage();
    }

    // Topic management
    public bool $showTopicModal = false;
    public ?string $editingTopicId = null;
    public string $topicName = '';

    public bool $showArchived = false;
    public ?string $categoryToRestore = null;
    public ?string $categoryToForceDelete = null;
    public bool $showRestoreCategoryModal = false;
    public bool $showForceDeleteCategoryModal = false;

    public function toggleArchived(): void
    {
        $this->showArchived = !$this->showArchived;
        $this->resetPage();
    }

    public function updatedTopicFilter(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->topicFilter = null;
        $this->resetPage();
    }

    public bool $showArchivedTopics = false;
    public ?string $topicToRestore = null;
    public ?string $topicToForceDelete = null;
    public bool $showRestoreTopicModal = false;
    public bool $showForceDeleteTopicModal = false;

    public function toggleArchivedTopics(): void
    {
        $this->showArchivedTopics = !$this->showArchivedTopics;
    }

    public function confirmRestoreTopic(string $topicId, string $topicName): void
    {
        $this->topicToRestore = $topicId;
        $this->topicToDeleteName = $topicName;
        $this->showRestoreTopicModal = true;
    }

    public function restoreTopic(): void
    {
        if (!$this->topicToRestore) return;
        $topic = auth()->user()->topics()->onlyTrashed()->find($this->topicToRestore);
        if ($topic) {
            $topic->restore();
            session()->flash('message', 'Topic restored successfully.');
        }
        $this->showRestoreTopicModal = false;
        $this->topicToRestore = null;
    }

    public function confirmForceDeleteTopic(string $topicId, string $topicName): void
    {
        $this->topicToForceDelete = $topicId;
        $this->topicToDeleteName = $topicName;
        $this->showForceDeleteTopicModal = true;
    }

    public function forceDeleteTopic(): void
    {
        if (!$this->topicToForceDelete) return;
        $topic = auth()->user()->topics()->onlyTrashed()->find($this->topicToForceDelete);
        if ($topic) {
            $topic->forceDelete();
            session()->flash('message', 'Topic permanently deleted.');
        }
        $this->showForceDeleteTopicModal = false;
        $this->topicToForceDelete = null;
    }

    public function with(): array
    {
        $user = auth()->user();
        return [
            'categories' => $user->categories()
                ->when($this->showArchived, fn($q) => $q->onlyTrashed(), fn($q) => $q->withoutTrashed())
                ->with('topic')
                ->when($this->search, fn($q) => $q->where('title', 'like', "%{$this->search}%"))
                ->when($this->topicFilter, fn($q) => $q->where('topic_id', $this->topicFilter))
                ->withCount([
                    'answers as base_count' => fn($q) => $q->where('position', '<=', 10),
                    'answers as friction_count' => fn($q) => $q->where('position', '>', 10),
                ])
                ->when($this->sortBy === 'topic', function($q) {
                    $q->orderBy(
                        \App\Models\Topic::select('name')
                            ->whereColumn('topics.id', 'categories.topic_id')
                            ->limit(1),
                        $this->sortDirection
                    );
                }, function($q) {
                    $q->orderBy($this->sortBy, $this->sortDirection);
                })
                ->paginate($this->perPage),
            'totalCategories' => $user->categories()->count(),
            'topics' => $user->topics()
                ->when($this->showArchivedTopics, fn($q) => $q->onlyTrashed(), fn($q) => $q->withoutTrashed())
                ->withCount('categories')
                ->orderBy('name')
                ->get(),
            'packs' => CategoryPackManager::listForUser($user),
        ];
    }

    public function openTopicModal(?Topic $topic = null): void
    {
        if ($topic && $topic->exists) {
            $this->editingTopicId = $topic->id;
            $this->topicName = $topic->name;
        } else {
            $this->editingTopicId = null;
            $this->topicName = '';
        }
        $this->showTopicModal = true;
    }

    public function closeTopicModal(): void
    {
        $this->showTopicModal = false;
        $this->editingTopicId = null;
        $this->topicName = '';
    }

    public function saveTopic(): void
    {
        $this->validate(['topicName' => 'required|string|max:255']);

        if ($this->editingTopicId) {
            auth()->user()->topics()->where('id', $this->editingTopicId)->update(['name' => $this->topicName]);
            session()->flash('message', 'Topic updated successfully.');
        } else {
            auth()->user()->topics()->create(['name' => $this->topicName]);
            session()->flash('message', 'Topic created successfully.');
        }

        $this->closeTopicModal();
    }

    public function confirmDeleteTopic(string $topicId, string $topicName): void
    {
        $this->topicToDelete = $topicId;
        $this->topicToDeleteName = $topicName;
        $this->showDeleteTopicModal = true;
    }

    public function cancelDeleteTopic(): void
    {
        $this->showDeleteTopicModal = false;
        $this->topicToDelete = null;
        $this->topicToDeleteName = null;
    }

    public function deleteTopic(): void
    {
        if (!$this->topicToDelete) return;

        $topic = auth()->user()->topics()->find($this->topicToDelete);
        if ($topic) {
            if ($this->topicFilter === $topic->id) {
                $this->topicFilter = null;
            }
            $topic->delete();
            session()->flash('message', 'Topic archived successfully. Categories have been unassigned.');
        }
        $this->cancelDeleteTopic();
    }

    public function confirmDeleteCategory(string $categoryId, string $categoryTitle): void
    {
        $this->categoryToDelete = $categoryId;
        $this->categoryToDeleteName = $categoryTitle;
        $this->showDeleteCategoryModal = true;
    }

    public function cancelDeleteCategory(): void
    {
        $this->showDeleteCategoryModal = false;
        $this->categoryToDelete = null;
        $this->categoryToDeleteName = null;
    }

    public function deleteCategory(): void
    {
        if (!$this->categoryToDelete) return;

        $category = auth()->user()->categories()->find($this->categoryToDelete);
        if ($category) {
            $category->delete();
            session()->flash('message', 'Category archived successfully.');
        }
        $this->cancelDeleteCategory();
    }

    public function confirmRestoreCategory(string $categoryId, string $categoryTitle): void
    {
        $this->categoryToRestore = $categoryId;
        $this->categoryToDeleteName = $categoryTitle;
        $this->showRestoreCategoryModal = true;
    }

    public function cancelRestoreCategory(): void
    {
        $this->showRestoreCategoryModal = false;
        $this->categoryToRestore = null;
        $this->categoryToDeleteName = null;
    }

    public function restoreCategory(): void
    {
        if (!$this->categoryToRestore) return;

        $category = auth()->user()->categories()->onlyTrashed()->find($this->categoryToRestore);
        if ($category) {
            $category->restore();
            session()->flash('message', 'Category restored successfully.');
        }
        $this->cancelRestoreCategory();
    }

    public function confirmForceDeleteCategory(string $categoryId, string $categoryTitle): void
    {
        $this->categoryToForceDelete = $categoryId;
        $this->categoryToDeleteName = $categoryTitle;
        $this->showForceDeleteCategoryModal = true;
    }

    public function cancelForceDeleteCategory(): void
    {
        $this->showForceDeleteCategoryModal = false;
        $this->categoryToForceDelete = null;
        $this->categoryToDeleteName = null;
    }

    public function forceDeleteCategory(): void
    {
        if (!$this->categoryToForceDelete) return;

        $category = auth()->user()->categories()->onlyTrashed()->find($this->categoryToForceDelete);
        if ($category) {
            $category->forceDelete();
            session()->flash('message', 'Category permanently deleted.');
        }
        $this->cancelForceDeleteCategory();
    }

    public function setCategoryTopic(Category $category, ?string $topicId): void
    {
        // Use route model binding + additional check for safety
        if ($category->user_id !== auth()->id()) return;
        $category->update(['topic_id' => $topicId ?: null]);
    }

    public function togglePlayed(Category $category): void
    {
        if ($category->user_id !== auth()->id()) return;
        $category->update([
            'played_at' => $category->played_at ? null : now(),
        ]);
    }

    public function openPacksModal(): void
    {
        $this->confirmingRemovePackKey = null;
        $this->packFeedbackMessage = null;
        $this->packFeedbackError = null;
        $this->showPacksModal = true;
    }

    public function closePacksModal(): void
    {
        $this->showPacksModal = false;
        $this->confirmingRemovePackKey = null;
        $this->packFeedbackMessage = null;
        $this->packFeedbackError = null;
    }

    public function importPack(string $packKey): void
    {
        $this->confirmingRemovePackKey = null;
        $this->packFeedbackMessage = null;
        $this->packFeedbackError = null;

        $meta = CategoryPackManager::find($packKey);
        if (!$meta) {
            $this->packFeedbackError = 'Unknown category pack.';
            return;
        }

        try {
            $count = CategoryPackManager::importForUser($packKey, auth()->id());
            $this->packFeedbackMessage = "Imported {$count} categories from {$meta['name']}.";
            $this->resetPage();
        } catch (\Throwable $e) {
            $this->packFeedbackError = "Failed to import {$meta['name']}: " . $e->getMessage();
        }
    }

    public function requestRemovePack(string $packKey): void
    {
        $this->packFeedbackMessage = null;
        $this->packFeedbackError = null;
        $this->confirmingRemovePackKey = $packKey;
    }

    public function cancelRemovePack(): void
    {
        $this->confirmingRemovePackKey = null;
    }

    public function removePack(string $packKey): void
    {
        $this->confirmingRemovePackKey = null;
        $this->packFeedbackMessage = null;
        $this->packFeedbackError = null;

        $meta = CategoryPackManager::find($packKey);
        if (!$meta) {
            $this->packFeedbackError = 'Unknown category pack.';
            return;
        }

        try {
            $user = auth()->user();
            $count = CategoryPackManager::removeForUser($packKey, $user);

            // Reset topic filter if the filtered topic was archived alongside the pack
            if ($this->topicFilter && !$user->topics()->where('id', $this->topicFilter)->exists()) {
                $this->topicFilter = null;
            }

            $this->packFeedbackMessage = "Archived {$count} categories from {$meta['name']}.";
            $this->resetPage();
        } catch (\Throwable $e) {
            $this->packFeedbackError = "Failed to remove {$meta['name']}: " . $e->getMessage();
        }
    }
}; ?>

<div class="max-w-[105rem] mx-auto px-4 sm:px-6 lg:px-8 xl:px-10 py-5">
    @php
        $activePacksCount = collect($packs)->where('is_imported', true)->count();
        $totalPacksCount = count($packs);
    @endphp

    <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4 pb-4 mb-5 border-b border-white/10">
        <div>
            <p class="fx-kicker mb-1">Content Library</p>
            <h1 class="fx-display text-3xl text-white leading-none">Categories</h1>
        </div>
        <div class="flex flex-wrap items-center gap-2.5">
            <button type="button" wire:click="openPacksModal" class="fx-btn fx-btn-ghost">
                <svg class="w-4 h-4 text-signal shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                </svg>
                <span>Category Packs</span>
                <span class="fx-tabular text-[10px] px-1.5 py-0.5 rounded bg-surface-elev border border-white/15 {{ $activePacksCount > 0 ? 'text-safe' : 'text-slate-400' }}">
                    {{ $activePacksCount }}/{{ $totalPacksCount }}
                </span>
            </button>
            <a href="{{ route('categories.create') }}" class="fx-btn fx-btn-primary">
                + New Category
            </a>
        </div>
    </div>

    @if (session('message'))
        <div wire:key="flash-msg-{{ md5(session('message')) }}-{{ now()->timestamp }}"
             x-data="{ show: true }"
             x-init="setTimeout(() => show = false, 4000)"
             x-show="show"
             x-transition.opacity.duration.200ms
             class="fixed top-16 right-5 z-40 max-w-md flex items-center gap-3 px-4 py-3 rounded-lg bg-surface-elev border border-safe/50 text-safe text-sm font-medium shadow-2xl">
            <span class="flex-1">{{ session('message') }}</span>
            <button type="button" @click="show = false" class="text-slate-400 hover:text-white leading-none text-base cursor-pointer">&times;</button>
        </div>
    @endif

    @if (session('error'))
        <div wire:key="flash-err-{{ md5(session('error')) }}-{{ now()->timestamp }}"
             x-data="{ show: true }"
             x-init="setTimeout(() => show = false, 5000)"
             x-show="show"
             x-transition.opacity.duration.200ms
             class="fixed top-16 right-5 z-40 max-w-md flex items-center gap-3 px-4 py-3 rounded-lg bg-surface-elev border border-friction/50 text-friction text-sm font-medium shadow-2xl">
            <span class="flex-1">{{ session('error') }}</span>
            <button type="button" @click="show = false" class="text-slate-400 hover:text-white leading-none text-base cursor-pointer">&times;</button>
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-[16rem_1fr] gap-5 items-start">
        <!-- Topics Sidebar -->
        <aside class="fx-card p-4">
            <div class="flex items-start justify-between gap-2 mb-3">
                <div>
                    <h2 class="fx-display text-lg text-white leading-none">Topics</h2>
                    <button wire:click="toggleArchivedTopics"
                            class="fx-kicker !text-[10px] mt-1 transition cursor-pointer {{ $showArchivedTopics ? '!text-gold' : 'hover:text-slate-300' }}">
                        {{ $showArchivedTopics ? 'Showing Archived' : 'Show Archived' }}
                    </button>
                </div>
                <button wire:click="openTopicModal" class="text-xs font-bold uppercase tracking-wider text-signal hover:text-white transition cursor-pointer">
                    + Add
                </button>
            </div>

            <div class="space-y-1">
                @if(!$showArchivedTopics)
                    <button wire:click="$set('topicFilter', null)"
                            class="w-full text-left px-3 py-2 rounded-md text-xs font-semibold flex items-center justify-between transition cursor-pointer {{ $topicFilter === null ? 'bg-signal text-canvas' : 'text-slate-300 hover:bg-surface-elev' }}">
                        <span>All Topics</span>
                        <span class="fx-tabular opacity-75">{{ $totalCategories }}</span>
                    </button>
                @endif

                @foreach($topics as $topic)
                    <div class="flex items-center gap-1 group">
                        <button wire:click="$set('topicFilter', '{{ $topic->id }}')"
                                class="flex-1 min-w-0 text-left px-3 py-2 rounded-md text-xs font-semibold flex items-center justify-between gap-2 transition cursor-pointer {{ $topicFilter === $topic->id ? 'bg-signal text-canvas' : 'text-slate-300 hover:bg-surface-elev' }}">
                            <span class="truncate">{{ $topic->name }}</span>
                            <span class="fx-tabular opacity-75 shrink-0">{{ $topic->categories_count }}</span>
                        </button>
                        <div class="opacity-0 group-hover:opacity-100 transition flex shrink-0">
                            @if($topic->trashed())
                                <button wire:click="confirmRestoreTopic('{{ $topic->id }}', '{{ addslashes($topic->name) }}')"
                                        class="p-1 text-safe hover:text-white cursor-pointer" title="Restore Topic">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                                    </svg>
                                </button>
                                <button wire:click="confirmForceDeleteTopic('{{ $topic->id }}', '{{ addslashes($topic->name) }}')"
                                        class="p-1 text-friction hover:text-white cursor-pointer" title="Permanently Delete">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                    </svg>
                                </button>
                            @else
                                <button wire:click="openTopicModal('{{ $topic->id }}')" class="p-1 text-slate-400 hover:text-white cursor-pointer" title="Edit Topic">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/>
                                    </svg>
                                </button>
                                <button wire:click="confirmDeleteTopic('{{ $topic->id }}', '{{ addslashes($topic->name) }}')" class="p-1 text-slate-400 hover:text-friction cursor-pointer" title="Archive Topic">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                    </svg>
                                </button>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </aside>

        <!-- Main Categories Table -->
        <div class="min-w-0 space-y-4">
            <!-- Search & Filters -->
            <div class="flex flex-wrap items-center gap-2.5">
                <div class="flex-1 min-w-[200px] relative">
                    <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search categories..." class="fx-input pl-9">
                    <svg class="w-4 h-4 text-slate-500 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                </div>

                @if($search || $topicFilter)
                    <button wire:click="clearFilters" class="fx-btn fx-btn-subtle">
                        Clear Filters
                    </button>
                @endif

                <button wire:click="toggleArchived"
                        class="fx-btn border {{ $showArchived ? 'bg-gold/10 border-gold/40 text-gold' : 'fx-btn-ghost' }}">
                    {{ $showArchived ? 'Viewing Archived' : 'Show Archived' }}
                </button>
            </div>

            @if($categories->isEmpty())
                <div class="fx-card p-10 min-h-[22rem] flex flex-col items-center justify-center text-center">
                    <p class="fx-kicker mb-2">No Categories Found</p>
                    <p class="text-sm text-slate-400 mb-5">Try adjusting your filters or create a new Top-10 category.</p>
                    <div class="flex flex-wrap justify-center gap-3">
                        @if($search || $topicFilter)
                            <button wire:click="clearFilters" class="fx-btn fx-btn-ghost">Clear Filters</button>
                        @else
                            <button type="button" wire:click="openPacksModal" class="fx-btn fx-btn-ghost">Browse Category Packs</button>
                        @endif
                        <a href="{{ route('categories.create') }}" class="fx-btn fx-btn-primary">+ Create Category</a>
                    </div>
                </div>
            @else
                <div class="fx-card overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-separate border-spacing-0">
                            <thead class="bg-surface-elev">
                                <tr>
                                    <th class="px-4 py-3 fx-kicker w-[40%] border-b border-white/10">
                                        <button wire:click="sort('title')" class="inline-flex items-center gap-1 hover:text-white transition cursor-pointer">
                                            Title
                                            <svg class="w-3.5 h-3.5 {{ $sortBy === 'title' ? 'text-white' : 'text-slate-600' }} {{ $sortBy === 'title' && $sortDirection === 'desc' ? 'rotate-180' : '' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7"/></svg>
                                        </button>
                                    </th>
                                    <th class="px-4 py-3 fx-kicker w-[16%] border-b border-white/10">
                                        <button wire:click="sort('topic')" class="inline-flex items-center gap-1 hover:text-white transition cursor-pointer">
                                            Topic
                                            <svg class="w-3.5 h-3.5 {{ $sortBy === 'topic' ? 'text-white' : 'text-slate-600' }} {{ $sortBy === 'topic' && $sortDirection === 'desc' ? 'rotate-180' : '' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7"/></svg>
                                        </button>
                                    </th>
                                    <th class="px-4 py-3 fx-kicker text-center w-[10%] border-b border-white/10">Base</th>
                                    <th class="px-4 py-3 fx-kicker text-center w-[10%] border-b border-white/10">Friction</th>
                                    <th class="px-4 py-3 fx-kicker text-center w-[10%] border-b border-white/10">
                                        <button wire:click="sort('played_at')" class="inline-flex items-center gap-1 hover:text-white transition cursor-pointer">
                                            Status
                                            <svg class="w-3.5 h-3.5 {{ $sortBy === 'played_at' ? 'text-white' : 'text-slate-600' }} {{ $sortBy === 'played_at' && $sortDirection === 'desc' ? 'rotate-180' : '' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7"/></svg>
                                        </button>
                                    </th>
                                    <th class="px-4 py-3 fx-kicker text-right w-[14%] border-b border-white/10">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="text-sm">
                                @foreach($categories as $category)
                                    <tr wire:key="category-row-{{ $category->id }}"
                                        class="hover:bg-surface-elev/70 [&>td]:border-b [&>td]:border-white/[0.06] last:[&>td]:border-b-0">
                                        <td class="px-4 py-3">
                                            <a href="{{ route('categories.show', $category) }}" class="font-semibold text-white hover:text-signal transition block">
                                                {{ $category->title }}
                                            </a>
                                            @if($category->attribution)
                                                <span class="fx-tabular text-[11px] text-slate-400 block mt-0.5">{{ $category->attribution }}</span>
                                            @endif
                                        </td>
                                        <td class="px-4 py-3" wire:click.stop>
                                            @php
                                                $rowTopicOptions = array_merge(
                                                    [['value' => '', 'label' => 'None']],
                                                    $topics->map(fn($t) => ['value' => $t->id, 'label' => $t->name])->values()->all()
                                                );
                                            @endphp
                                            <x-fx-select
                                                :options="$rowTopicOptions"
                                                :value="$category->topic_id"
                                                placeholder="None"
                                                :compact="true"
                                                :min-menu-width="180"
                                                trigger-class="bg-transparent border border-transparent hover:border-white/15 hover:bg-surface text-slate-300 hover:text-white -ml-2"
                                                on-select="$wire.setCategoryTopic('{{ $category->id }}', value)"
                                            />
                                        </td>
                                        <td class="px-4 py-3 text-center fx-tabular text-xs font-bold">
                                            <span class="{{ $category->base_count >= 10 ? 'text-safe' : 'text-gold' }}">
                                                {{ $category->base_count }}/10
                                            </span>
                                        </td>
                                        <td class="px-4 py-3 text-center fx-tabular text-xs font-bold">
                                            <span class="{{ $category->friction_count >= 1 ? 'text-friction' : 'text-gold' }}">
                                                {{ $category->friction_count }}/5
                                            </span>
                                        </td>
                                        <td class="px-4 py-3 text-center" wire:click.stop>
                                            <button wire:click="togglePlayed('{{ $category->id }}')"
                                                    class="fx-badge border cursor-pointer transition {{ $category->played_at ? 'bg-surface-elev text-slate-400 border-white/10 hover:text-white' : 'bg-safe/10 text-safe border-safe/35 hover:bg-safe/20' }}">
                                                {{ $category->played_at ? 'Played' : 'New' }}
                                            </button>
                                        </td>
                                        <td class="px-4 py-3 text-right whitespace-nowrap" wire:click.stop>
                                            @if($category->trashed())
                                                <button wire:click="confirmRestoreCategory('{{ $category->id }}', '{{ addslashes($category->title) }}')"
                                                        class="text-safe hover:text-white text-xs font-bold uppercase tracking-wider mr-3 cursor-pointer">
                                                    Restore
                                                </button>
                                                <button wire:click="confirmForceDeleteCategory('{{ $category->id }}', '{{ addslashes($category->title) }}')"
                                                        class="text-friction hover:text-white text-xs font-bold uppercase tracking-wider cursor-pointer">
                                                    Burn
                                                </button>
                                            @else
                                                <a href="{{ route('categories.edit', $category) }}"
                                                   class="text-signal hover:text-white text-xs font-bold uppercase tracking-wider mr-3">
                                                    Edit
                                                </a>
                                                <button wire:click="confirmDeleteCategory('{{ $category->id }}', '{{ addslashes($category->title) }}')"
                                                        class="text-slate-400 hover:text-friction text-xs font-bold uppercase tracking-wider cursor-pointer">
                                                    Archive
                                                </button>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
                    <div class="flex items-center gap-4 text-slate-400">
                        <span class="fx-tabular">
                            {{ $categories->firstItem() ?? 0 }}–{{ $categories->lastItem() ?? 0 }} of {{ $categories->total() }}
                        </span>
                        <div class="flex items-center gap-1">
                            <span class="text-slate-500 mr-1">Per page:</span>
                            @foreach([10, 20, 50] as $size)
                                <button wire:click="$set('perPage', {{ $size }})"
                                        class="px-2 py-1 rounded fx-tabular font-bold transition cursor-pointer {{ $perPage === $size ? 'bg-signal text-canvas' : 'text-slate-400 hover:text-white hover:bg-surface-elev' }}">
                                    {{ $size }}
                                </button>
                            @endforeach
                        </div>
                    </div>
                    <div>
                        {{ $categories->links('vendor.livewire.simple') }}
                    </div>
                </div>
            @endif
        </div>
    </div>

    <!-- Topic Modal -->
    @if($showTopicModal)
        <div class="fixed inset-0 z-50 overflow-y-auto" aria-modal="true">
            <div class="flex min-h-screen items-center justify-center p-4">
                <div class="fixed inset-0 bg-black/75" wire:click="closeTopicModal"></div>
                <div class="relative fx-card w-full max-w-md overflow-hidden">
                    <div class="px-5 py-3.5 border-b border-white/10 bg-surface-elev flex justify-between items-center">
                        <h3 class="fx-display text-lg text-white">{{ $editingTopicId ? 'Edit Topic' : 'New Topic' }}</h3>
                        <button wire:click="closeTopicModal" class="text-slate-400 hover:text-white text-xl leading-none cursor-pointer">&times;</button>
                    </div>
                    <form wire:submit="saveTopic" class="p-5 space-y-4">
                        <div>
                            <label class="block fx-kicker mb-1.5">Topic Name</label>
                            <input type="text" wire:model="topicName" placeholder="e.g., Geography, Movies, Science" class="fx-input" autofocus>
                            @error('topicName') <p class="text-friction text-xs mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div class="flex justify-end gap-2.5">
                            <button type="button" wire:click="closeTopicModal" class="fx-btn fx-btn-ghost">Cancel</button>
                            <button type="submit" class="fx-btn fx-btn-primary">{{ $editingTopicId ? 'Update' : 'Create' }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif

    <!-- Category Packs Manager Modal -->
    @if($showPacksModal)
        <div class="fixed inset-0 z-50 overflow-y-auto" aria-modal="true">
            <div class="flex min-h-screen items-center justify-center p-4">
                <div class="fixed inset-0 bg-black/80"
                     wire:click="closePacksModal"
                     wire:loading.class="pointer-events-none"
                     wire:target="importPack,removePack"></div>
                <div class="relative fx-card w-full max-w-2xl max-h-[88vh] overflow-hidden flex flex-col">
                    <div class="px-5 py-4 border-b border-white/10 bg-surface-elev flex items-start justify-between gap-4">
                        <div>
                            <p class="fx-kicker">Built-in Collections</p>
                            <h3 class="fx-display text-2xl text-white leading-tight">Category Packs</h3>
                            <p class="text-xs text-slate-400 mt-1">
                                Import or remove themed packs anytime. Removing a pack only archives that pack's categories.
                            </p>
                        </div>
                        <button type="button"
                                wire:click="closePacksModal"
                                wire:loading.attr="disabled"
                                wire:target="importPack,removePack"
                                class="text-slate-400 hover:text-white disabled:opacity-40 text-2xl leading-none cursor-pointer px-1">&times;</button>
                    </div>

                    <div class="p-5 overflow-y-auto space-y-3.5 custom-scrollbar">
                        @if($packFeedbackMessage)
                            <div class="px-3.5 py-2.5 rounded-lg bg-safe/10 border border-safe/35 text-safe text-xs font-medium">
                                {{ $packFeedbackMessage }}
                            </div>
                        @endif

                        @if($packFeedbackError)
                            <div class="px-3.5 py-2.5 rounded-lg bg-friction/10 border border-friction/35 text-friction text-xs font-medium">
                                {{ $packFeedbackError }}
                            </div>
                        @endif

                        <div wire:loading.flex wire:target="importPack,removePack"
                             class="items-center gap-3 px-3.5 py-2.5 rounded-lg bg-signal/10 border border-signal/35 text-xs text-signal font-medium">
                            <svg class="w-4 h-4 animate-spin shrink-0" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                                <path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z"></path>
                            </svg>
                            <span>Updating your category library...</span>
                        </div>

                        @foreach($packs as $pack)
                            @php
                                $isConfirmingRemove = $confirmingRemovePackKey === $pack['key'];
                                $accentBorder = match($pack['accent']) {
                                    'friction' => 'border-l-friction',
                                    'gold' => 'border-l-gold',
                                    'safe' => 'border-l-safe',
                                    default => 'border-l-signal',
                                };
                                $badgeClasses = match($pack['accent']) {
                                    'friction' => 'bg-friction/15 text-friction border-friction/35',
                                    'gold' => 'bg-gold/15 text-gold border-gold/35',
                                    'safe' => 'bg-safe/15 text-safe border-safe/35',
                                    default => 'bg-signal/15 text-signal border-signal/35',
                                };
                                $visibleTopics = array_slice($pack['topics'], 0, 5);
                                $extraTopicsCount = max(0, count($pack['topics']) - count($visibleTopics));
                            @endphp

                            <div wire:key="pack-card-{{ $pack['key'] }}"
                                 class="fx-subcard border-l-[3px] {{ $accentBorder }} p-4 space-y-3">
                                <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3">
                                    <div class="min-w-0 space-y-1.5">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <h4 class="fx-display text-lg text-white leading-none">{{ $pack['name'] }}</h4>
                                            <span class="fx-badge border {{ $badgeClasses }}">{{ $pack['badge'] }}</span>
                                            @if($pack['is_imported'])
                                                <span class="fx-badge bg-safe/15 text-safe border border-safe/35">
                                                    Imported · {{ $pack['imported_count'] }}
                                                </span>
                                            @else
                                                <span class="fx-badge bg-surface text-slate-400 border border-white/10">
                                                    {{ $pack['category_count'] }} Categories
                                                </span>
                                            @endif
                                        </div>

                                        <p class="text-xs text-slate-300 leading-relaxed">
                                            {{ $pack['description'] }}
                                        </p>

                                        @if(!empty($visibleTopics))
                                            <div class="flex flex-wrap items-center gap-1.5 pt-1">
                                                @foreach($visibleTopics as $topicName)
                                                    <span class="px-2 py-0.5 rounded bg-canvas border border-white/10 text-[10px] fx-tabular uppercase tracking-wider text-slate-400">
                                                        {{ $topicName }}
                                                    </span>
                                                @endforeach
                                                @if($extraTopicsCount > 0)
                                                    <span class="text-[10px] fx-tabular uppercase tracking-wider text-slate-500">
                                                        +{{ $extraTopicsCount }} more
                                                    </span>
                                                @endif
                                            </div>
                                        @endif
                                    </div>

                                    <div class="flex items-center gap-2 shrink-0 sm:pt-0.5">
                                        @if($pack['is_imported'])
                                            @if($isConfirmingRemove)
                                                <button type="button"
                                                        wire:click="cancelRemovePack"
                                                        wire:loading.attr="disabled"
                                                        wire:target="importPack,removePack"
                                                        class="fx-btn fx-btn-ghost !py-1.5 !px-3">
                                                    Cancel
                                                </button>
                                                <button type="button"
                                                        wire:click="removePack('{{ $pack['key'] }}')"
                                                        wire:loading.attr="disabled"
                                                        wire:target="importPack,removePack"
                                                        class="fx-btn fx-btn-danger !py-1.5 !px-3">
                                                    Confirm Remove
                                                </button>
                                            @else
                                                <button type="button"
                                                        wire:click="requestRemovePack('{{ $pack['key'] }}')"
                                                        wire:loading.attr="disabled"
                                                        wire:target="importPack,removePack"
                                                        class="fx-btn bg-friction/10 text-friction border border-friction/35 hover:bg-friction/20 !py-1.5 !px-3.5">
                                                    Remove
                                                </button>
                                            @endif
                                        @else
                                            <button type="button"
                                                    wire:click="importPack('{{ $pack['key'] }}')"
                                                    wire:loading.attr="disabled"
                                                    wire:target="importPack,removePack"
                                                    class="fx-btn fx-btn-primary !py-1.5 !px-3.5">
                                                Import Pack
                                            </button>
                                        @endif
                                    </div>
                                </div>

                                @if($isConfirmingRemove)
                                    <div class="pt-2.5 border-t border-white/10 text-xs text-slate-400">
                                        Archives all <strong class="text-white">{{ $pack['imported_count'] }}</strong> categories from <strong class="text-white">{{ $pack['name'] }}</strong>. You can re-import this pack anytime.
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>

                    <div class="px-5 py-3 border-t border-white/10 bg-surface-elev flex items-center justify-between gap-3">
                        <span class="fx-tabular text-[11px] text-slate-400">
                            {{ $activePacksCount }} of {{ $totalPacksCount }} packs active
                        </span>
                        <button type="button"
                                wire:click="closePacksModal"
                                wire:loading.attr="disabled"
                                wire:target="importPack,removePack"
                                class="fx-btn fx-btn-ghost">
                            Done
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- Delete Topic Modal (Archive) -->
    @if($showDeleteTopicModal)
        <div class="fixed inset-0 z-50 overflow-y-auto" aria-modal="true">
            <div class="flex min-h-screen items-center justify-center p-4">
                <div class="fixed inset-0 bg-black/75" wire:click="cancelDeleteTopic"></div>
                <div class="relative fx-card w-full max-w-md overflow-hidden">
                    <div class="px-5 py-3.5 border-b border-white/10 bg-surface-elev flex justify-between items-center">
                        <h3 class="fx-display text-lg text-gold">Archive Topic</h3>
                        <button wire:click="cancelDeleteTopic" class="text-slate-400 hover:text-white text-xl leading-none cursor-pointer">&times;</button>
                    </div>
                    <div class="p-5">
                        <p class="text-sm text-slate-200 mb-1.5">Archive <strong class="text-white">{{ $topicToDeleteName }}</strong>?</p>
                        <p class="text-xs text-slate-400 mb-5">Categories will be unassigned, not deleted.</p>
                        <div class="flex justify-end gap-2.5">
                            <button wire:click="cancelDeleteTopic" class="fx-btn fx-btn-ghost">Cancel</button>
                            <button wire:click="deleteTopic" class="fx-btn bg-gold text-canvas">Archive Topic</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- Restore Topic Modal -->
    @if($showRestoreTopicModal)
        <div class="fixed inset-0 z-50 overflow-y-auto" aria-modal="true">
            <div class="flex min-h-screen items-center justify-center p-4">
                <div class="fixed inset-0 bg-black/75" wire:click="$set('showRestoreTopicModal', false)"></div>
                <div class="relative fx-card w-full max-w-md overflow-hidden">
                    <div class="px-5 py-3.5 border-b border-white/10 bg-surface-elev flex justify-between items-center">
                        <h3 class="fx-display text-lg text-safe">Restore Topic</h3>
                        <button wire:click="$set('showRestoreTopicModal', false)" class="text-slate-400 hover:text-white text-xl leading-none cursor-pointer">&times;</button>
                    </div>
                    <div class="p-5">
                        <p class="text-sm text-slate-300 mb-5">Restore <strong class="text-white">{{ $topicToDeleteName }}</strong> to active topics?</p>
                        <div class="flex justify-end gap-2.5">
                            <button wire:click="$set('showRestoreTopicModal', false)" class="fx-btn fx-btn-ghost">Cancel</button>
                            <button wire:click="restoreTopic" class="fx-btn fx-btn-safe">Restore Topic</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- Force Delete Topic Modal -->
    @if($showForceDeleteTopicModal)
        <div class="fixed inset-0 z-50 overflow-y-auto" aria-modal="true">
            <div class="flex min-h-screen items-center justify-center p-4">
                <div class="fixed inset-0 bg-black/75" wire:click="$set('showForceDeleteTopicModal', false)"></div>
                <div class="relative fx-card w-full max-w-md overflow-hidden">
                    <div class="px-5 py-3.5 border-b border-white/10 bg-surface-elev flex justify-between items-center">
                        <h3 class="fx-display text-lg text-friction">Permanently Delete Topic</h3>
                        <button wire:click="$set('showForceDeleteTopicModal', false)" class="text-slate-400 hover:text-white text-xl leading-none cursor-pointer">&times;</button>
                    </div>
                    <div class="p-5">
                        <p class="text-sm text-slate-200 mb-1.5">Permanently delete <strong class="text-white">{{ $topicToDeleteName }}</strong>?</p>
                        <p class="text-xs text-friction mb-5">This cannot be undone.</p>
                        <div class="flex justify-end gap-2.5">
                            <button wire:click="$set('showForceDeleteTopicModal', false)" class="fx-btn fx-btn-ghost">Cancel</button>
                            <button wire:click="forceDeleteTopic" class="fx-btn fx-btn-danger">Delete Forever</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- Delete Category Modal (Archive) -->
    @if($showDeleteCategoryModal)
        <div class="fixed inset-0 z-50 overflow-y-auto" aria-modal="true">
            <div class="flex min-h-screen items-center justify-center p-4">
                <div class="fixed inset-0 bg-black/75" wire:click="cancelDeleteCategory"></div>
                <div class="relative fx-card w-full max-w-md overflow-hidden">
                    <div class="px-5 py-3.5 border-b border-white/10 bg-surface-elev flex justify-between items-center">
                        <h3 class="fx-display text-lg text-gold">Archive Category</h3>
                        <button wire:click="cancelDeleteCategory" class="text-slate-400 hover:text-white text-xl leading-none cursor-pointer">&times;</button>
                    </div>
                    <div class="p-5">
                        <p class="text-sm text-slate-200 mb-1.5">Archive <strong class="text-white">{{ $categoryToDeleteName }}</strong>?</p>
                        <p class="text-xs text-slate-400 mb-5">It will be hidden from new games and can be restored anytime.</p>
                        <div class="flex justify-end gap-2.5">
                            <button wire:click="cancelDeleteCategory" class="fx-btn fx-btn-ghost">Cancel</button>
                            <button wire:click="deleteCategory" class="fx-btn bg-gold text-canvas">Archive Category</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- Restore Category Modal -->
    @if($showRestoreCategoryModal)
        <div class="fixed inset-0 z-50 overflow-y-auto" aria-modal="true">
            <div class="flex min-h-screen items-center justify-center p-4">
                <div class="fixed inset-0 bg-black/75" wire:click="cancelRestoreCategory"></div>
                <div class="relative fx-card w-full max-w-md overflow-hidden">
                    <div class="px-5 py-3.5 border-b border-white/10 bg-surface-elev flex justify-between items-center">
                        <h3 class="fx-display text-lg text-safe">Restore Category</h3>
                        <button wire:click="cancelRestoreCategory" class="text-slate-400 hover:text-white text-xl leading-none cursor-pointer">&times;</button>
                    </div>
                    <div class="p-5">
                        <p class="text-sm text-slate-300 mb-5">Restore <strong class="text-white">{{ $categoryToDeleteName }}</strong> to your active library?</p>
                        <div class="flex justify-end gap-2.5">
                            <button wire:click="cancelRestoreCategory" class="fx-btn fx-btn-ghost">Cancel</button>
                            <button wire:click="restoreCategory" class="fx-btn fx-btn-safe">Restore</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- Force Delete Category Modal -->
    @if($showForceDeleteCategoryModal)
        <div class="fixed inset-0 z-50 overflow-y-auto" aria-modal="true">
            <div class="flex min-h-screen items-center justify-center p-4">
                <div class="fixed inset-0 bg-black/75" wire:click="cancelForceDeleteCategory"></div>
                <div class="relative fx-card w-full max-w-md overflow-hidden">
                    <div class="px-5 py-3.5 border-b border-white/10 bg-surface-elev flex justify-between items-center">
                        <h3 class="fx-display text-lg text-friction">Permanently Delete</h3>
                        <button wire:click="cancelForceDeleteCategory" class="text-slate-400 hover:text-white text-xl leading-none cursor-pointer">&times;</button>
                    </div>
                    <div class="p-5">
                        <p class="text-sm text-slate-200 mb-1.5">Permanently delete <strong class="text-white">{{ $categoryToDeleteName }}</strong>?</p>
                        <p class="text-xs text-friction mb-5">This cannot be undone.</p>
                        <div class="flex justify-end gap-2.5">
                            <button wire:click="cancelForceDeleteCategory" class="fx-btn fx-btn-ghost">Cancel</button>
                            <button wire:click="forceDeleteCategory" class="fx-btn fx-btn-danger">Delete Forever</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
