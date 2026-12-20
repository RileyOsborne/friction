@props([
    'presentation' => false,
    'game' => null,
])

@php
    $topAnswersCount = $game?->top_answers_count ?? 10;
    $frictionPenalty = $game?->friction_penalty ?? -5;
    $notOnListPenalty = $game?->not_on_list_penalty ?? -3;
    $doubleMultiplier = $game?->double_multiplier ?? 2;
    $doublesPerPlayer = $game?->doubles_per_player ?? 1;
    $maxAnswersPerCategory = $game?->max_answers_per_category ?? 15;
    $isBlind = $game?->isBlindMode() ?? false;
    $isTeam = $game?->isTeamMode() ?? false;
@endphp

<div class="{{ $presentation ? 'space-y-[1rem]' : 'space-y-4' }}">
    <div class="grid md:grid-cols-3 {{ $presentation ? 'gap-[1.25rem]' : 'gap-4' }}">
        <div class="fx-subcard {{ $presentation ? 'p-[1.3rem]' : 'p-4' }} flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between mb-2">
                    <span class="fx-kicker {{ $presentation ? '!text-[0.8rem]' : '' }} text-safe">Top {{ $topAnswersCount }}</span>
                    <span class="fx-tabular font-bold text-safe {{ $presentation ? 'text-[1.1rem]' : 'text-sm' }}">+1 to +{{ $topAnswersCount }}</span>
                </div>
                <p class="{{ $presentation ? 'text-[1.12rem] leading-relaxed' : 'text-sm leading-relaxed' }} text-slate-300">
                    Rank <strong class="text-white whitespace-nowrap">#1 = +1 pt</strong>, <strong class="text-white whitespace-nowrap">#5 = +5 pts</strong>, up to <strong class="text-safe whitespace-nowrap">#{{ $topAnswersCount }} = +{{ $topAnswersCount }} pts</strong>.
                    @if($isBlind)
                        <strong class="text-white">Blind answers</strong> — duplicates allowed.
                    @elseif($isTeam)
                        <strong class="text-white">Unique picks</strong> — majority vote locks your team's answer.
                    @else
                        <strong class="text-white">One unique answer</strong> per player each round.
                    @endif
                </p>
            </div>
        </div>

        <div class="fx-friction-card {{ $presentation ? 'p-[1.3rem]' : 'p-4' }} flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between mb-2">
                    <span class="fx-kicker {{ $presentation ? '!text-[0.8rem]' : '' }} !text-friction">Friction Zone</span>
                    <span class="fx-tabular font-bold text-friction {{ $presentation ? 'text-[1.1rem]' : 'text-sm' }}">{{ $frictionPenalty }} pts</span>
                </div>
                <p class="{{ $presentation ? 'text-[1.12rem] leading-relaxed' : 'text-sm leading-relaxed' }} text-slate-200">
                    Answers <strong class="text-white">#{{ $topAnswersCount + 1 }}–#{{ $maxAnswersPerCategory }}</strong> trigger Friction for <strong class="text-friction">{{ $frictionPenalty }} pts</strong>.
                    Off-list answers cost <strong class="text-slate-200">{{ $notOnListPenalty }} pts</strong>.
                </p>
            </div>
        </div>

        <div class="bg-[#231d0f] border border-gold/45 rounded-lg {{ $presentation ? 'p-[1.3rem]' : 'p-4' }} flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between mb-2">
                    <span class="fx-kicker {{ $presentation ? '!text-[0.8rem]' : '' }} !text-gold">{{ $doubleMultiplier }}× Double</span>
                    <span class="fx-tabular font-bold text-gold {{ $presentation ? 'text-[1.1rem]' : 'text-sm' }}">{{ $doublesPerPlayer }}× / Game</span>
                </div>
                <p class="{{ $presentation ? 'text-[1.12rem] leading-relaxed' : 'text-sm leading-relaxed' }} text-slate-300">
                    Lock in during <strong class="text-white">Category Intro</strong> before answering starts ({{ $doublesPerPlayer === 1 ? 'once' : $doublesPerPlayer . '×' }} per game) — doubles points or penalties.
                </p>
            </div>
        </div>
    </div>

    <div class="fx-subcard border-signal/30 bg-signal/[0.06] {{ $presentation ? 'px-[1.4rem] py-[0.85rem] flex items-center justify-center gap-[0.9rem] text-center' : 'px-4 py-3 flex flex-col sm:flex-row sm:items-center gap-2 sm:gap-3' }}">
        <span class="fx-badge bg-signal/15 text-signal border border-signal/35 shrink-0 {{ $presentation ? '!text-[0.78rem] !px-[0.7rem] !py-[0.2rem]' : '' }}">Smart Matching</span>
        <p class="{{ $presentation ? 'text-[1.08rem]' : 'text-xs sm:text-sm' }} text-slate-200 leading-snug">
            <strong class="text-white">Typo-friendly matching is built in</strong> — and the Game Master can override any match if it's clear you meant an answer on the list.
        </p>
    </div>
</div>
