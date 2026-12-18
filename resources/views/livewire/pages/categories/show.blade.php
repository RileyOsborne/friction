<?php

use App\Models\Category;
use Livewire\Volt\Component;
use Livewire\Attributes\Layout;

new #[Layout('components.layouts.app')] class extends Component {
    public Category $category;

    public function mount(Category $category): void
    {
        abort_unless($category->user_id === auth()->id(), 403);
        $this->category = $category->load(['topic', 'answers']);
    }

    public function getTitle(): string
    {
        return $this->category->title;
    }
}; ?>

<div class="max-w-[80rem] mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8 min-h-[calc(100vh-3.5rem)] flex flex-col justify-center space-y-5">
    <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4 pb-4 border-b border-white/10">
        <div>
            <a href="{{ route('categories.index') }}" class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-surface-elev border border-white/12 hover:border-white/30 text-[11px] fx-tabular font-bold uppercase tracking-wider text-slate-300 hover:text-white transition mb-2.5">
                <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M15 19l-7-7 7-7"/>
                </svg>
                <span>Categories</span>
            </a>
            <h1 class="fx-display text-3xl text-white leading-tight">{{ $category->title }}</h1>
            <div class="flex flex-wrap items-center gap-2 mt-2">
                @if($category->topic)
                    <span class="fx-badge bg-surface-elev text-slate-300 border border-white/10">{{ $category->topic->name }}</span>
                @endif
                @if($category->attribution)
                    <span class="fx-badge bg-signal/10 text-signal border border-signal/35">{{ $category->attribution }}</span>
                @endif
                <span class="fx-badge border {{ $category->played_at ? 'bg-surface-elev text-slate-400 border-white/10' : 'bg-safe/10 text-safe border-safe/35' }}">
                    {{ $category->played_at ? 'Played' : 'New' }}
                </span>
            </div>
            @if($category->description)
                <p class="text-sm text-slate-300 mt-2.5">{{ $category->description }}</p>
            @endif
        </div>
        <a href="{{ route('categories.edit', $category) }}" class="fx-btn fx-btn-primary self-start sm:self-auto">
            Edit Category
        </a>
    </div>

    <!-- Top 10 Answers -->
    <section class="fx-card p-5">
        <div class="flex items-center justify-between mb-3.5">
            <h2 class="fx-display text-lg text-white">Top 10 Answers</h2>
            <span class="fx-kicker text-safe">+1 to +10 pts</span>
        </div>

        <div class="space-y-1.5">
            @foreach($category->answers->filter(fn($a) => $a->position <= 10) as $answer)
                <div class="fx-subcard px-3.5 py-2 flex items-center gap-3 text-sm">
                    <span class="w-7 text-right fx-tabular text-xs font-bold text-slate-500">#{{ $answer->position }}</span>
                    <span class="flex-1 text-white font-semibold">{{ $answer->text }}</span>
                    @if($answer->stat)
                        <span class="fx-tabular text-xs text-slate-400">{{ $answer->stat }}</span>
                    @endif
                    <span class="fx-tabular text-xs font-bold text-safe w-10 text-right">+{{ $answer->position }}</span>
                </div>
            @endforeach
        </div>
    </section>

    <!-- Friction Answers -->
    @php
        $frictionAnswers = $category->answers->filter(fn($a) => $a->position > 10);
    @endphp
    @if($frictionAnswers->isNotEmpty())
        <section class="fx-card p-5 border-friction/50">
            <div class="flex items-center justify-between mb-3.5">
                <h2 class="fx-display text-lg text-friction">Friction Zone</h2>
                <span class="fx-kicker !text-friction">-5 pts each</span>
            </div>

            <div class="space-y-1.5">
                @foreach($frictionAnswers as $answer)
                    <div class="fx-friction-card px-3.5 py-2 flex items-center gap-3 text-sm">
                        <span class="w-7 text-right fx-tabular text-xs font-bold text-friction">#{{ $answer->position }}</span>
                        <span class="flex-1 text-white font-semibold">{{ $answer->text }}</span>
                        @if($answer->stat)
                            <span class="fx-tabular text-xs text-slate-400">{{ $answer->stat }}</span>
                        @endif
                        <span class="fx-tabular text-xs font-bold text-friction w-10 text-right">-5</span>
                    </div>
                @endforeach
            </div>
        </section>
    @endif
</div>
