<?php

use Livewire\Volt\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

new #[Layout('components.layouts.app')] #[Title('Rules')] class extends Component {
    //
}; ?>

<div class="max-w-[92rem] mx-auto px-4 sm:px-6 lg:px-8 py-8 min-h-[calc(100vh-3.5rem)] flex flex-col justify-center space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4 pb-5 border-b border-white/10">
        <div>
            <p class="fx-kicker mb-1">Official Match Guide</p>
            <h1 class="fx-display text-3xl sm:text-4xl text-white leading-none flex items-center gap-3">
                <span>How to Play</span>
                <x-brand-logo size="text-3xl sm:text-4xl" />
            </h1>
        </div>
        @auth
            <a href="{{ route('games.create') }}" class="fx-btn fx-btn-primary">
                + Start a Game
            </a>
        @else
            <a href="{{ route('player.join') }}" class="fx-btn fx-btn-primary">
                Join a Game &rarr;
            </a>
        @endauth
    </div>

    <!-- The Goal -->
    <section class="fx-card p-5 sm:p-6">
        <p class="fx-kicker mb-1.5">Objective</p>
        <p class="text-sm sm:text-base text-slate-200 leading-relaxed">
            Players take turns naming items from a <strong class="text-white">Top 10</strong> list. The twist: you want to name items
            <strong class="text-safe">closer to #10</strong> than #1, because deeper ranks earn more points — but overshoot into #11–15 and you hit <strong class="text-friction">Friction</strong>.
        </p>
    </section>

    <!-- Scoring Breakdown -->
    <section class="fx-card p-5 sm:p-6">
        <p class="fx-kicker mb-4">Scoring Breakdown</p>
        <x-rules-display />
    </section>

    <!-- Example Round -->
    <section class="fx-card p-5 sm:p-6">
        <div class="flex items-center justify-between gap-2 mb-4">
            <div>
                <p class="fx-kicker mb-1">Walkthrough</p>
                <h2 class="fx-display text-xl text-white">Example Round</h2>
            </div>
            <span class="fx-badge bg-surface-elev text-slate-300 border border-white/10">Top 10 List</span>
        </div>

        <p class="text-sm text-slate-300 mb-4">
            <span class="text-slate-500 font-semibold">Category:</span> "Top 10 Countries by Aerospace Parts Development"
        </p>

        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-2.5 text-sm">
            <div class="fx-subcard px-3.5 py-2.5 flex items-center justify-between gap-2">
                <span class="text-slate-300"><strong class="text-white">Player A</strong> &rarr; "United States" <span class="fx-tabular text-xs text-slate-400">(#1)</span></span>
                <span class="fx-tabular font-bold text-safe shrink-0">+1</span>
            </div>
            <div class="fx-subcard px-3.5 py-2.5 flex items-center justify-between gap-2">
                <span class="text-slate-300"><strong class="text-white">Player B</strong> &rarr; "France" <span class="fx-tabular text-xs text-slate-400">(#5)</span></span>
                <span class="fx-tabular font-bold text-safe shrink-0">+5</span>
            </div>
            <div class="fx-subcard px-3.5 py-2.5 flex items-center justify-between gap-2">
                <span class="text-slate-300"><strong class="text-white">Player C</strong> &rarr; "South Korea" <span class="fx-tabular text-xs text-slate-400">(#10)</span></span>
                <span class="fx-tabular font-bold text-safe shrink-0">+10</span>
            </div>
            <div class="bg-[#231d0f] border border-gold/45 rounded-lg px-3.5 py-2.5 flex items-center justify-between gap-2">
                <span class="text-slate-200"><strong class="text-white">Player D</strong> &rarr; "Japan" <span class="fx-tabular text-xs text-gold">(#8 · 2×)</span></span>
                <span class="fx-tabular font-bold text-gold shrink-0">+16</span>
            </div>
            <div class="fx-friction-card px-3.5 py-2.5 flex items-center justify-between gap-2">
                <span class="text-slate-200"><strong class="text-white">Player E</strong> &rarr; "Brazil" <span class="fx-tabular text-xs text-friction">(#12 Friction)</span></span>
                <span class="fx-tabular font-bold text-friction shrink-0">-5</span>
            </div>
            <div class="bg-[#1e171f] border border-slate-500/40 rounded-lg px-3.5 py-2.5 flex items-center justify-between gap-2">
                <span class="text-slate-200"><strong class="text-white">Player F</strong> &rarr; "Iceland" <span class="fx-tabular text-xs text-slate-400">(Not on list)</span></span>
                <span class="fx-tabular font-bold text-friction shrink-0">-3</span>
            </div>
        </div>
    </section>
</div>
