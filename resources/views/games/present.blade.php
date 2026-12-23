<x-layouts.presentation title="Presentation">
    @php
        $baseUrl = join_base_url();
        $joinUrl = $baseUrl . '/join';
        $fullJoinUrl = $game->join_code ? $baseUrl . '/join/' . $game->join_code : null;
    @endphp
    <div id="presentation-container" class="w-screen h-screen flex flex-col px-[3.2rem] py-[1.8rem] gap-[1.4rem] overflow-hidden">
        <!-- Persistent Broadcast Header -->
        <header class="flex items-center justify-between shrink-0">
            <div class="flex items-center gap-[1.2rem]">
                <x-brand-logo size="text-[2.2rem]" />
                <span class="w-px h-[1.5rem] bg-white/15"></span>
                <span id="persistent-phase-label" class="fx-tabular text-[0.95rem] font-bold uppercase tracking-[0.14em] text-slate-300">
                    {{ $game->name }}
                </span>
            </div>
            @if($game->join_code)
                <div id="persistent-join-pill" class="fx-card px-[1rem] py-[0.42rem] flex items-center gap-[0.8rem] border-white/15">
                    <span class="fx-tabular text-[0.9rem] text-slate-300 font-medium">{{ preg_replace('#^https?://#', '', $joinUrl) }}</span>
                    <span class="w-px h-[1.1rem] bg-white/15"></span>
                    <span class="fx-tabular text-[1.05rem] font-extrabold tracking-[0.16em] text-signal">{{ $game->join_code }}</span>
                </div>
            @endif
        </header>

        <!-- Main Viewport Stage (scales cleanly from 768p -> 1080p -> 2K -> 4K) -->
        <div class="flex-1 min-h-0 flex items-center justify-center">
            <!-- Rules Slide -->
            <div id="slide-rules" class="hidden w-full max-w-[96rem] mx-auto animate-fade-in space-y-[1.15rem]">
                <div class="flex items-center justify-between gap-[2rem]">
                    <div class="text-left">
                        <p class="fx-kicker !text-[0.85rem] mb-[0.35rem]">Match Briefing</p>
                        <h1 class="fx-display text-[3.8rem] text-white leading-none flex items-center gap-[1rem]">
                            <span>How to Play</span>
                            <x-brand-logo size="text-[3.8rem]" />
                        </h1>
                    </div>

                    @if($fullJoinUrl)
                        <div class="fx-card px-[1.3rem] py-[0.9rem] flex items-center gap-[1.1rem] shrink-0">
                            <div class="bg-white p-[0.45rem] rounded-[0.5rem] shrink-0">
                                <img src="https://api.qrserver.com/v1/create-qr-code/?size=220x220&data={{ urlencode($fullJoinUrl) }}"
                                     alt="Scan to Join QR Code"
                                     class="w-[5.6rem] h-[5.6rem] block">
                            </div>
                            <div class="space-y-[0.2rem]">
                                <p class="fx-kicker !text-[0.72rem] text-signal">Still Time to Join</p>
                                <p class="fx-tabular text-[1.9rem] font-extrabold tracking-[0.14em] text-white leading-none">{{ $game->join_code }}</p>
                                <p class="fx-tabular text-[0.85rem] text-slate-300 font-medium">{{ $joinUrl }}</p>
                            </div>
                        </div>
                    @endif
                </div>

                <div class="fx-card p-[1.45rem]">
                    <p class="text-[1.4rem] text-slate-200 leading-relaxed text-center">
                        Name items from a <strong class="text-white">Top {{ $game->top_answers_count }}</strong> list.
                        Aim <strong class="text-safe">closer to #{{ $game->top_answers_count }}</strong> than #1 — higher positions earn more points, while #{{ $game->top_answers_count + 1 }}–#{{ $game->max_answers_per_category }} trigger <strong class="text-friction">Friction</strong>.
                        @if($game->isBlindMode())
                            <span class="text-gold font-semibold">Blind Mode: everyone answers at once — duplicates allowed!</span>
                        @elseif($game->isTeamMode())
                            <span class="text-signal font-semibold">Team Mode: huddle on your devices — majority vote locks your unique pick!</span>
                        @else
                            <span class="text-slate-300">Each player must give a unique answer.</span>
                        @endif
                    </p>
                </div>

                <x-rules-display :game="$game" :presentation="true" />

                <div class="fx-card p-[1.35rem]">
                    <div class="flex items-center justify-between mb-[1rem]">
                        <span class="fx-kicker !text-[0.8rem] text-signal">Example Round</span>
                        <span class="text-[1.05rem] text-slate-300 font-semibold">"Top {{ $game->top_answers_count }} Countries by Aerospace Parts Development"</span>
                    </div>
                    <div class="grid grid-cols-3 gap-[0.9rem] text-[1.05rem]">
                        <div class="fx-subcard p-[0.95rem] flex items-center justify-between">
                            <span class="text-slate-200"><strong class="text-white">USA</strong> <span class="fx-tabular text-slate-400">#1</span></span>
                            <span class="fx-tabular font-bold text-safe">+1</span>
                        </div>
                        <div class="fx-subcard p-[0.95rem] flex items-center justify-between">
                            <span class="text-slate-200"><strong class="text-white">France</strong> <span class="fx-tabular text-slate-400">#5</span></span>
                            <span class="fx-tabular font-bold text-safe">+5</span>
                        </div>
                        <div class="fx-subcard p-[0.95rem] flex items-center justify-between">
                            <span class="text-slate-200"><strong class="text-white">S. Korea</strong> <span class="fx-tabular text-slate-400">#{{ $game->top_answers_count }}</span></span>
                            <span class="fx-tabular font-bold text-safe">+{{ $game->top_answers_count }}</span>
                        </div>
                        <div class="bg-[#231d0f] border border-gold/45 rounded-[0.5rem] p-[0.95rem] flex items-center justify-between">
                            <span class="text-slate-200"><strong class="text-white">Japan</strong> <span class="fx-tabular text-gold">#8 · {{ $game->double_multiplier }}×</span></span>
                            <span class="fx-tabular font-bold text-gold">+{{ 8 * $game->double_multiplier }}</span>
                        </div>
                        <div class="fx-friction-card p-[0.95rem] flex items-center justify-between">
                            <span class="text-slate-200"><strong class="text-white">Brazil</strong> <span class="fx-tabular text-friction">#{{ $game->top_answers_count + 2 }} Friction</span></span>
                            <span class="fx-tabular font-bold text-friction">{{ $game->friction_penalty }}</span>
                        </div>
                        <div class="bg-[#1e171f] border border-slate-500/40 rounded-[0.5rem] p-[0.95rem] flex items-center justify-between">
                            <span class="text-slate-200"><strong class="text-white">Iceland</strong> <span class="fx-tabular text-slate-400">Not on list</span></span>
                            <span class="fx-tabular font-bold text-friction">{{ $game->not_on_list_penalty }}</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Intro Slide -->
            <div id="slide-intro" class="hidden w-full max-w-[92rem] mx-auto text-center animate-scale-in">
                <p id="round-number" class="fx-tabular text-[1.6rem] font-extrabold text-signal uppercase tracking-[0.3em] mb-[1.2rem]">Round 1</p>
                <h1 id="category-title" class="fx-display text-[6.5rem] text-white leading-[1.02] mb-[1.4rem]">Category Title</h1>
                <div id="category-attribution-wrap" class="hidden mb-[1rem]">
                    <span id="category-attribution" class="inline-flex items-center px-[1.2rem] py-[0.4rem] rounded-[0.45rem] bg-surface border border-white/15 fx-tabular text-[1.15rem] font-bold uppercase tracking-[0.12em] text-signal"></span>
                </div>
                <p id="category-description" class="hidden text-[1.75rem] text-slate-300 max-w-[68rem] mx-auto leading-relaxed"></p>
                <p id="intro-double-hint" class="mt-[2.2rem] fx-tabular text-[1.05rem] font-bold uppercase tracking-[0.18em] text-gold/85">
                    Lock in {{ $game->double_multiplier }}× Double on your device before answering begins
                </p>
            </div>

            <!-- Collecting Slide -->
            <div id="slide-collecting" class="hidden w-full max-w-[108rem] mx-auto h-full flex flex-col justify-center gap-[1.4rem] animate-fade-in">
                <div class="text-center space-y-[0.45rem]">
                    <p class="fx-tabular text-[1.05rem] font-bold text-slate-400 uppercase tracking-[0.22em]">
                        Round <span id="collecting-round">1</span> · Collecting Answers
                    </p>
                    <h1 id="collecting-category" class="fx-display text-[3.8rem] text-white leading-tight">Category Title</h1>
                    <div id="collecting-meta" class="hidden flex flex-wrap items-center justify-center gap-x-[1rem] gap-y-[0.35rem] pt-[0.2rem]">
                        <span id="collecting-attribution" class="hidden inline-flex items-center px-[0.8rem] py-[0.2rem] rounded-[0.35rem] bg-surface border border-white/15 fx-tabular text-[0.9rem] font-bold uppercase tracking-[0.1em] text-signal"></span>
                        <span id="collecting-description" class="hidden text-[1.15rem] text-slate-300 font-medium"></span>
                    </div>
                </div>

                <!-- Turn & Timer Bar -->
                <div id="current-turn-display" class="hidden flex justify-center">
                    <!-- Countdown Timer (Active Player) -->
                    <div id="countdown-timer" class="hidden fx-card border-gold/40 px-[2.4rem] py-[1.2rem] flex items-center gap-[2rem]">
                        <div class="text-left">
                            <div id="countdown-kicker" class="fx-kicker !text-[0.8rem] !text-gold">Thinking Time</div>
                            <div class="text-[1.5rem] font-bold text-slate-200">
                                <span id="countdown-player-name" class="text-white font-extrabold">Player</span>
                                <span id="countdown-action-text">answers first</span>
                            </div>
                        </div>
                        <span class="w-px h-[3.2rem] bg-white/10"></span>
                        <span id="countdown-display" class="fx-tabular text-[4.2rem] font-extrabold text-gold leading-none">60</span>
                    </div>

                    <!-- Untimed / On The Clock Bar -->
                    <div id="countup-timer" class="hidden fx-card border-signal/40 px-[2.4rem] py-[1.2rem] flex items-center gap-[2rem]">
                        <div class="text-left">
                            <div class="fx-kicker !text-[0.8rem] text-signal">On The Clock</div>
                            <div class="text-[1.7rem] font-extrabold text-white">
                                <span id="countup-player-name">Player</span> <span class="text-slate-400 font-semibold">is up</span>
                            </div>
                        </div>
                        <span class="w-px h-[3.2rem] bg-white/10"></span>
                        <span id="countup-display" class="fx-tabular text-[1.4rem] font-extrabold uppercase tracking-wider text-slate-400 leading-none">No Timer</span>
                    </div>

                    <!-- All Answered -->
                    <div id="all-answered" class="hidden bg-safe/10 border border-safe/40 rounded-[0.625rem] px-[2.4rem] py-[1rem]">
                        <p class="fx-display text-[2.4rem] text-safe tracking-wide">All Answers Locked In</p>
                    </div>
                </div>

                <!-- Turn Order Strip -->
                <div id="turn-order" class="hidden flex flex-col items-center gap-[0.6rem]">
                    <span class="fx-kicker !text-[0.75rem]">Answer Order</span>
                    <div id="turn-order-players" class="flex flex-wrap justify-center gap-[0.65rem]"></div>
                </div>

                <p id="collecting-prompt" class="text-center text-[1.6rem] text-signal font-bold">Give your answers now</p>

                <!-- Collected Answers Grid (grows from center for any player count) -->
                <div id="collected-answers" class="flex flex-wrap justify-center items-stretch gap-[1rem] mx-auto w-full max-w-[108rem]"></div>

                <p class="text-center text-[0.95rem] text-slate-400">
                    <span class="text-signal font-semibold">Smart Matching:</span> Minor typos are matched automatically — and the Game Master can override any match.
                </p>
            </div>

            <!-- Reveal Slide (Top 10 + Friction Zone — zero green/player color clash, matte tiles) -->
            <div id="slide-reveal" class="hidden w-full max-w-[112rem] mx-auto h-full flex flex-col justify-center gap-[1.3rem] animate-fade-in">
                <div class="text-center space-y-[0.3rem]">
                    <p class="fx-tabular text-[0.95rem] font-bold text-slate-400 uppercase tracking-[0.2em]">
                        Round <span id="reveal-round">1</span> · Board Reveal
                    </p>
                    <h2 id="reveal-category" class="fx-display text-[3.2rem] text-white leading-[1.04]">Category Title</h2>
                    <div id="reveal-meta" class="hidden flex flex-wrap items-center justify-center gap-x-[0.9rem] gap-y-[0.25rem]">
                        <span id="reveal-attribution" class="hidden inline-flex items-center px-[0.7rem] py-[0.15rem] rounded-[0.35rem] bg-surface border border-white/15 fx-tabular text-[0.82rem] font-bold uppercase tracking-[0.1em] text-signal"></span>
                        <span id="reveal-description" class="hidden text-[1.02rem] text-slate-300 font-medium"></span>
                    </div>
                </div>

                <!-- Top 10 Grid -->
                <div id="reveal-top10" class="grid grid-cols-5 gap-[0.95rem]"></div>

                <!-- Friction Zone -->
                <div id="friction-zone" class="hidden space-y-[0.85rem]">
                    <div class="flex items-center gap-[1.2rem]">
                        <div class="h-px flex-1 bg-gradient-to-r from-transparent via-friction/40 to-friction/40"></div>
                        <h3 class="fx-display text-[1.3rem] text-friction tracking-[0.22em]">FRICTION ZONE · {{ $game->friction_penalty }} PTS</h3>
                        <div class="h-px flex-1 bg-gradient-to-l from-transparent via-friction/40 to-friction/40"></div>
                    </div>
                    <div id="reveal-friction" class="grid grid-cols-5 gap-[0.95rem]"></div>
                </div>

                <!-- Off-List Answers Strip (shown once all slots are revealed so Blind/missed answers are visible) -->
                <div id="reveal-offlist-wrap" class="hidden space-y-[0.55rem]">
                    <div class="flex items-center gap-[1rem]">
                        <div class="h-px flex-1 bg-white/10"></div>
                        <span class="fx-kicker !text-[0.78rem] text-slate-400">Off List · {{ $game->not_on_list_penalty }} Pts</span>
                        <div class="h-px flex-1 bg-white/10"></div>
                    </div>
                    <div id="reveal-offlist" class="flex flex-wrap justify-center gap-[0.75rem]"></div>
                </div>
            </div>

            <!-- Scores Slide -->
            <div id="slide-scores" class="hidden w-full max-w-[104rem] mx-auto text-center animate-fade-in space-y-[2.2rem]">
                <div>
                    <p class="fx-kicker !text-[0.9rem] mb-[0.4rem]">Standings Update</p>
                    <h2 id="scores-title" class="fx-display text-[3.8rem] text-white leading-none">Round Complete</h2>
                </div>
                <div id="scores-container" class="flex flex-wrap justify-center gap-[1.4rem] items-stretch"></div>
            </div>

            <!-- Game Over Slide -->
            <div id="slide-gameover" class="hidden w-full max-w-[108rem] mx-auto text-center animate-scale-in space-y-[1.8rem]">
                <div>
                    <p class="fx-kicker !text-[0.95rem] text-gold mb-[0.35rem]">Match Complete</p>
                    <h1 class="fx-display text-[4.5rem] text-white leading-none">Final Standings</h1>
                </div>
                <div id="final-scores-container" class="flex flex-wrap justify-center gap-[1.4rem] items-stretch"></div>
                <div id="final-awards-wrap" class="hidden space-y-[0.75rem]">
                    <div class="flex items-center gap-[1rem] max-w-[96rem] mx-auto">
                        <div class="h-px flex-1 bg-white/12"></div>
                        <span class="fx-kicker !text-[0.82rem] text-gold">Match Awards</span>
                        <div class="h-px flex-1 bg-white/12"></div>
                    </div>
                    <div id="final-awards-container" class="flex flex-wrap justify-center gap-[1rem] max-w-[104rem] mx-auto"></div>
                </div>
            </div>

            <!-- Lobby Slide (fits 100% cleanly on 768p -> 1080p -> 2K -> 4K with zero clipping!) -->
            <div id="slide-lobby" class="hidden w-full max-w-[100rem] mx-auto h-full flex flex-col justify-center gap-[1.8rem] animate-fade-in">
                <div class="text-center">
                    <h1 class="leading-none mb-[0.4rem]">
                        <x-brand-logo size="text-[6.2rem]" />
                    </h1>
                    <p class="fx-tabular text-[1.15rem] text-slate-400 uppercase tracking-[0.28em]">Join on your device to play</p>
                </div>

                <div class="grid grid-cols-12 gap-[1.8rem] items-stretch">
                    <!-- Join Info Card -->
                    <div class="col-span-6 fx-card p-[2.2rem] flex flex-col items-center justify-between text-center gap-[1.2rem]">
                        <div class="w-full space-y-[0.35rem]">
                            <p class="fx-kicker !text-[0.8rem]">1. Open Browser</p>
                            <p class="fx-tabular text-[1.65rem] text-signal font-bold break-all leading-tight" id="lobby-join-url">{{ $joinUrl }}</p>
                        </div>

                        <div class="w-full py-[1.1rem] bg-canvas border border-white/10 rounded-[0.625rem]">
                            <p class="fx-kicker !text-[0.75rem] mb-[0.3rem]">2. Enter Code</p>
                            <p class="fx-tabular text-[4.8rem] font-extrabold tracking-[0.18em] text-white leading-none" id="lobby-join-code">{{ $game->join_code ?? '------' }}</p>
                        </div>

                        <div class="flex flex-col items-center gap-[0.6rem]">
                            <span class="fx-kicker !text-[0.72rem]">Or Scan QR Code</span>
                            <div class="bg-white p-[0.85rem] rounded-[0.75rem]">
                                @if($fullJoinUrl)
                                    <img src="https://api.qrserver.com/v1/create-qr-code/?size=300x300&data={{ urlencode($fullJoinUrl) }}"
                                         alt="QR Code"
                                         class="w-[12.5rem] h-[12.5rem]"
                                         id="lobby-qr-code">
                                @else
                                    <div class="w-[12.5rem] h-[12.5rem] flex items-center justify-center text-slate-400 text-[1rem]" id="lobby-qr-placeholder">
                                        QR Code
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>

                    <!-- Players / Teams Roster Card -->
                    <div class="col-span-6 fx-card p-[2.2rem] flex flex-col min-h-0">
                        @php
                            $lobbyIsTeamMode = $game->isTeamMode();
                            $lobbyActivePlayers = $game->players->filter(fn($p) => $p->isActive());
                            $lobbyConnectedCount = $lobbyIsTeamMode
                                ? $lobbyActivePlayers->sum(fn($p) => $p->activeTeamMembers()->count())
                                : $lobbyActivePlayers->filter(fn($p) => $p->isConnected())->count();
                        @endphp
                        <div class="flex items-center justify-between pb-[1.1rem] mb-[1.1rem] border-b border-white/10">
                            <div>
                                <p class="fx-kicker !text-[0.78rem]">Lobby Roster</p>
                                <h2 id="lobby-roster-heading" class="fx-display text-[2.4rem] text-white leading-none mt-[0.2rem]">{{ $lobbyIsTeamMode ? 'Teams' : 'Players' }}</h2>
                            </div>
                            <span class="fx-tabular text-[1.5rem] font-bold text-signal" id="lobby-player-count">
                                @if($lobbyIsTeamMode)
                                    {{ $lobbyActivePlayers->count() }} {{ \Illuminate\Support\Str::plural('Team', $lobbyActivePlayers->count()) }} · {{ $lobbyConnectedCount }}
                                @else
                                    {{ $lobbyConnectedCount }}/{{ $lobbyActivePlayers->count() }}
                                @endif
                            </span>
                        </div>

                        <div id="lobby-players" class="space-y-[0.75rem] flex-1 overflow-y-auto pr-[0.3rem] custom-scrollbar">
                            @php
                                $activePlayers = $game->players->filter(fn($p) => $p->isActive())->sortBy('position');
                            @endphp
                            @forelse($activePlayers as $player)
                                @php $memberCount = $lobbyIsTeamMode ? $player->activeTeamMembers()->count() : 0; @endphp
                                <div class="fx-subcard px-[1.2rem] py-[0.95rem] flex items-center gap-[1rem]" data-player-id="{{ $player->id }}">
                                    <span class="w-[1rem] h-[1rem] rounded-full shrink-0" style="background-color: {{ $player->color }}"></span>
                                    <span class="text-[1.75rem] font-bold text-white truncate">{{ $player->name }}</span>
                                    @if($lobbyIsTeamMode)
                                        <span class="ml-auto fx-tabular px-[0.75rem] py-[0.3rem] rounded-[0.35rem] text-[0.85rem] font-bold uppercase tracking-wider border {{ $memberCount > 0 ? 'bg-safe/10 text-safe border-safe/35' : 'bg-surface text-slate-500 border-white/10' }}">
                                            {{ $memberCount }} {{ \Illuminate\Support\Str::plural('player', $memberCount) }}
                                        </span>
                                    @else
                                        <span class="ml-auto fx-tabular px-[0.75rem] py-[0.3rem] rounded-[0.35rem] text-[0.8rem] font-bold uppercase tracking-wider border {{ $player->isGmCreated() ? 'bg-surface text-slate-400 border-white/10' : ($player->isConnected() ? 'bg-safe/10 text-safe border-safe/35' : 'bg-surface text-slate-500 border-white/10') }}">
                                            {{ $player->isGmCreated() ? 'GM' : ($player->isConnected() ? 'Joined' : 'Wait') }}
                                        </span>
                                    @endif
                                </div>
                            @empty
                                <p class="text-slate-500 text-center py-[3rem] text-[1.4rem]">Waiting for {{ $lobbyIsTeamMode ? 'teams' : 'players' }} to join...</p>
                            @endforelse
                        </div>
                    </div>
                </div>

                <p class="text-center fx-tabular text-[0.95rem] text-slate-500 uppercase tracking-[0.2em]">
                    Game Master will start when everyone is ready
                </p>
            </div>
        </div>
    </div>

    <!-- Bottom Scoreboard Strip (shown on scoring slide) -->
    <div id="scoreboard-overlay" class="hidden fixed bottom-0 left-0 right-0 bg-surface/95 border-t border-white/10 py-[0.8rem] px-[2rem]">
        <div id="scoreboard-players" class="flex justify-center gap-[2.4rem]"></div>
    </div>

    @php
        $categories = [];
        foreach ($game->rounds as $round) {
            $categories[$round->round_number] = [
                'title' => $round->category->title,
                'source' => $round->category->source,
                'asOf' => $round->category->as_of,
                'attribution' => $round->category->attribution,
                'description' => $round->category->description,
                'answers' => $round->category->answers->sortBy('position')->map(fn($a) => [
                    'position' => $a->position,
                    'text' => $a->display_text,
                    'stat' => $a->stat,
                    'points' => $a->points,
                    'is_friction' => $a->is_friction,
                ])->values()->toArray(),
            ];
        }

        $currentRound = $game->rounds->where('round_number', $game->current_round)->first();

        $initialState = [
            'gameId' => $game->id,
            'gameMode' => $game->mode ?? 'classic',
            'allowDuplicates' => $game->allowsDuplicates(),
            'showRules' => (bool) $game->show_rules,
            'showJoinOverlay' => (bool) $game->show_join_overlay,
            'currentRound' => $game->current_round,
            'totalRounds' => (int) $game->total_rounds,
            'roundStatus' => $currentRound?->status,
            'currentSlide' => $currentRound?->current_slide ?? 0,
            'gameStatus' => $game->status,
            'joinCode' => $game->join_code,
            'playerCount' => $game->player_count,
            'revealedAnswers' => $currentRound?->status === 'revealing' || $currentRound?->status === 'friction' || $currentRound?->status === 'scoring'
                ? $currentRound->category->answers
                    ->where('position', '<=', $currentRound->current_slide)
                    ->map(fn($a) => [
                        'position' => $a->position,
                        'text' => $a->display_text,
                        'stat' => $a->stat,
                        'points' => $a->points,
                        'is_friction' => $a->is_friction,
                        'players' => $currentRound->playerAnswers
                            ->filter(fn($pa) => $pa->answer_id === $a->id)
                            ->map(fn($pa) => [
                                'id' => $pa->player_id,
                                'name' => $pa->player->name,
                                'color' => $pa->player->color,
                                'doubled' => (bool) $pa->was_doubled,
                            ])->values()->toArray(),
                    ])->values()->toArray()
                : [],
            'collectedAnswers' => $currentRound?->playerAnswers->map(function($pa) use ($game, $currentRound) {
                $isBlindCollecting = $game->isBlindMode() && $currentRound->status === 'collecting';
                $isUnanswered = $pa->input_text === null || trim((string) $pa->input_text) === '' || $pa->input_text === 'Timed Out';
                return [
                    'playerId' => $pa->player_id,
                    'playerName' => $pa->player->name,
                    'playerColor' => $pa->player->color,
                    'answerText' => $isBlindCollecting ? null : ($isUnanswered ? null : $pa->input_text),
                    'hidden' => $isBlindCollecting,
                    'noAnswer' => $isUnanswered,
                    'submitted' => true,
                ];
            })->values()->toArray(),
            'offListAnswers' => $currentRound?->playerAnswers
                ->filter(fn($pa) => $pa->answer_id === null && !($game->isBlindMode() && $currentRound->status === 'collecting'))
                ->map(function($pa) {
                    $isUnanswered = $pa->input_text === null || trim((string) $pa->input_text) === '' || $pa->input_text === 'Timed Out';
                    return [
                        'playerId' => $pa->player_id,
                        'playerName' => $pa->player->name,
                        'playerColor' => $pa->player->color,
                        'answerText' => $isUnanswered ? null : $pa->input_text,
                        'noAnswer' => $isUnanswered,
                        'doubled' => (bool) $pa->was_doubled,
                        'points' => (int) $pa->points_awarded,
                    ];
                })->values()->toArray() ?? [],
            'turnOrder' => [],
            'timerRunning' => (bool) $game->timer_running,
            'timerStartedAt' => $game->timer_started_at?->timestamp,
            'thinkingTime' => $game->thinking_time,
            'turnTime' => $game->turn_time ?? 15,
            'turnDuration' => 0,
            'currentTurnPlayerId' => null,
            'currentTurnPlayerName' => null,
            'currentTurnPlayerColor' => null,
            'currentTurnIndex' => null,
            'timerMode' => null,
            'allAnswered' => false,
            'categoryTitle' => $currentRound?->category->title,
            'categorySource' => $currentRound?->category->source,
            'categoryAsOf' => $currentRound?->category->as_of,
            'categoryAttribution' => $currentRound?->category->attribution,
            'categoryDescription' => $currentRound?->category->description,
            'hasFrictionAnswers' => $currentRound ? $currentRound->category->answers->contains(fn($a) => $a->position > $game->top_answers_count) : false,
            'maxAnswerPosition' => $currentRound ? (int) ($currentRound->category->answers->max('position') ?? 0) : 0,
            'players' => $game->players
                ->filter(fn($p) => $p->isActive())
                ->map(fn($p) => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'color' => $p->color,
                    'total_score' => $p->total_score,
                    'double_used' => $p->double_used,
                    'doubles_remaining' => $p->doublesRemaining(),
                    'is_connected' => $p->isConnected(),
                    'is_gm_created' => $p->isGmCreated(),
                    'is_gm_controlled' => $p->isGmControlled(),
                    'member_count' => $game->isTeamMode() ? $p->activeTeamMembers()->count() : 0,
                ])->values()->toArray(),
            'gameStats' => $game->status === 'completed'
                ? app(\App\Services\GameStatsService::class)->forGame($game)
                : null,
            'config' => [
                'topAnswersCount' => $game->top_answers_count,
                'frictionPenalty' => $game->friction_penalty,
                'notOnListPenalty' => $game->not_on_list_penalty,
                'doubleMultiplier' => $game->double_multiplier,
                'doublesPerPlayer' => $game->doubles_per_player,
                'maxAnswersPerCategory' => $game->max_answers_per_category,
            ],
        ];
    @endphp

    <script>
        const gameId = '{{ $game->id }}';
        const categories = @json($categories);
        const totalRounds = {{ $game->total_rounds }};
        const initialState = @json($initialState);
        const players = @json($game->players->keyBy('id'));
        const channel = new BroadcastChannel('friction-game-' + gameId);

        function escapeHtml(value) {
            if (value === null || value === undefined) return '';
            return String(value)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        function getContrastColor(hexcolor) {
            if (!hexcolor) return 'white';
            if (hexcolor.length === 4) {
                hexcolor = '#' + hexcolor[1] + hexcolor[1] + hexcolor[2] + hexcolor[2] + hexcolor[3] + hexcolor[3];
            }
            var r = parseInt(hexcolor.substr(1, 2), 16);
            var g = parseInt(hexcolor.substr(3, 2), 16);
            var b = parseInt(hexcolor.substr(5, 2), 16);
            var yiq = ((r * 299) + (g * 587) + (b * 114)) / 1000;
            return (yiq >= 128) ? '#090B10' : '#FFFFFF';
        }

        const slides = {
            lobby: document.getElementById('slide-lobby'),
            rules: document.getElementById('slide-rules'),
            intro: document.getElementById('slide-intro'),
            collecting: document.getElementById('slide-collecting'),
            reveal: document.getElementById('slide-reveal'),
            scores: document.getElementById('slide-scores'),
            gameover: document.getElementById('slide-gameover'),
        };

        const scoreboardOverlay = document.getElementById('scoreboard-overlay');
        const phaseLabel = document.getElementById('persistent-phase-label');

        function hideAllSlides() {
            Object.values(slides).forEach(function(slide) {
                slide.classList.add('hidden');
            });
        }

        var currentSlideName = null;
        var lastRevealFingerprint = null;
        var lastAnimatedSlideKey = null;

        function showSlide(name) {
            if (currentSlideName === name) return;
            if (name !== 'reveal') {
                lastRevealFingerprint = null;
            }
            hideAllSlides();
            if (slides[name]) {
                slides[name].classList.remove('hidden');
            }
            var joinPill = document.getElementById('persistent-join-pill');
            if (joinPill) {
                joinPill.classList.toggle('hidden', name === 'lobby' || name === 'rules');
            }
            currentSlideName = name;
        }

        function updateScoreboard(playerList) {
            var container = document.getElementById('scoreboard-players');
            if (!container) return;
            var sorted = playerList.slice().sort(function(a, b) { return b.total_score - a.total_score; });
            container.innerHTML = sorted.map(function(player) {
                return '<div class="flex items-center gap-[0.65rem]" data-player-id="' + player.id + '">' +
                    '<span class="w-[0.65rem] h-[0.65rem] rounded-full" style="background-color:' + player.color + '"></span>' +
                    '<span class="text-[1.05rem] font-semibold text-slate-300">' + player.name + '</span>' +
                    '<span class="fx-tabular text-[1.3rem] font-extrabold text-white player-score">' + player.total_score + '</span>' +
                '</div>';
            }).join('');
        }

        var timerInterval = null;
        var currentTimerMode = null;

        function renderTurnOrder(turnOrder, currentTurnPlayerId) {
            var container = document.getElementById('turn-order-players');
            if (!container || !turnOrder || turnOrder.length === 0) return;

            container.innerHTML = turnOrder.map(function(player, index) {
                var isCurrent = player.id === currentTurnPlayerId;
                var classes = isCurrent
                    ? 'bg-signal text-canvas border-signal font-extrabold'
                    : 'bg-surface text-slate-300 border-white/10 font-semibold';
                return '<div class="flex items-center gap-[0.55rem] px-[0.95rem] py-[0.4rem] rounded-[0.45rem] border text-[1rem] ' + classes + '">' +
                    '<span class="fx-tabular opacity-60">' + (index + 1) + '.</span>' +
                    '<span class="w-[0.55rem] h-[0.55rem] rounded-full" style="background-color:' + (isCurrent ? '#090B10' : player.color) + '"></span>' +
                    '<span>' + player.name + '</span>' +
                '</div>';
            }).join('');
        }

        function updateTurnDisplay(state) {
            var container = document.getElementById('current-turn-display');
            var countdownEl = document.getElementById('countdown-timer');
            var countupEl = document.getElementById('countup-timer');
            var allAnsweredEl = document.getElementById('all-answered');
            var promptEl = document.getElementById('collecting-prompt');

            if (!container) return;

            if (timerInterval) {
                clearInterval(timerInterval);
                timerInterval = null;
            }

            container.classList.remove('hidden');
            countdownEl.classList.add('hidden');
            countupEl.classList.add('hidden');
            allAnsweredEl.classList.add('hidden');
            if (promptEl) promptEl.classList.add('hidden');

            if (state.allAnswered) {
                allAnsweredEl.classList.remove('hidden');
                currentTimerMode = null;
                return;
            }

            if (state.gameMode === 'blind') {
                if (state.timerMode === 'countdown' && state.timerRunning && state.timerStartedAt) {
                    countdownEl.classList.remove('hidden');
                    currentTimerMode = 'countdown';

                    var kickerEl = document.getElementById('countdown-kicker');
                    var actionEl = document.getElementById('countdown-action-text');
                    var nameEl = document.getElementById('countdown-player-name');
                    var displayEl = document.getElementById('countdown-display');

                    if (kickerEl) kickerEl.textContent = 'Blind Round · Duplicates Allowed';
                    if (nameEl) {
                        nameEl.textContent = 'All Players';
                        nameEl.style.color = '#38BDF8';
                    }
                    if (actionEl) actionEl.textContent = 'answering simultaneously';

                    var duration = state.turnDuration || state.thinkingTime || 45;
                    var timerEndTime = state.timerStartedAt + duration;

                    function updateBlindCountdown() {
                        var nowSec = Math.floor(Date.now() / 1000);
                        var left = Math.max(0, timerEndTime - nowSec);
                        if (displayEl) {
                            displayEl.textContent = left;
                            displayEl.classList.toggle('text-friction', left <= 5);
                            displayEl.classList.toggle('text-gold', left > 5);
                        }
                        if (left <= 0) {
                            clearInterval(timerInterval);
                            timerInterval = null;
                        }
                    }

                    updateBlindCountdown();
                    timerInterval = setInterval(updateBlindCountdown, 500);
                } else {
                    countupEl.classList.remove('hidden');
                    currentTimerMode = 'none';
                    var nameEl = document.getElementById('countup-player-name');
                    var displayEl = document.getElementById('countup-display');
                    if (nameEl) {
                        nameEl.textContent = 'All Players';
                        nameEl.style.color = '#38BDF8';
                    }
                    if (displayEl) displayEl.textContent = 'Blind · Untimed';
                }
                return;
            }

            if (state.timerMode === 'countdown' && state.timerRunning && state.timerStartedAt) {
                countdownEl.classList.remove('hidden');
                currentTimerMode = 'countdown';

                var kickerEl = document.getElementById('countdown-kicker');
                var actionEl = document.getElementById('countdown-action-text');
                var nameEl = document.getElementById('countdown-player-name');
                var displayEl = document.getElementById('countdown-display');
                var isFirstTurn = state.currentTurnIndex === 0;

                if (kickerEl) {
                    kickerEl.textContent = isFirstTurn ? 'Thinking Time' : 'On The Clock';
                }
                if (actionEl) {
                    actionEl.textContent = isFirstTurn ? 'answers first' : 'is up';
                }
                if (nameEl) {
                    nameEl.textContent = state.currentTurnPlayerName || 'Player';
                    nameEl.style.color = state.currentTurnPlayerColor || '#FFFFFF';
                }

                var duration = state.turnDuration || (isFirstTurn ? (state.thinkingTime || 60) : (state.turnTime || 15));
                var timerEndTime = state.timerStartedAt + duration;

                function updateCountdown() {
                    var nowSec = Math.floor(Date.now() / 1000);
                    var left = Math.max(0, timerEndTime - nowSec);
                    if (displayEl) {
                        displayEl.textContent = left;
                        displayEl.classList.toggle('text-friction', left <= 5);
                        displayEl.classList.toggle('text-gold', left > 5);
                    }
                    if (left <= 0) {
                        clearInterval(timerInterval);
                        timerInterval = null;
                    }
                }

                updateCountdown();
                timerInterval = setInterval(updateCountdown, 500);
            } else if (state.currentTurnPlayerName) {
                countupEl.classList.remove('hidden');
                currentTimerMode = 'none';
                var nameEl = document.getElementById('countup-player-name');
                var displayEl = document.getElementById('countup-display');
                if (nameEl) {
                    nameEl.textContent = state.currentTurnPlayerName;
                    nameEl.style.color = state.currentTurnPlayerColor || '#FFFFFF';
                }
                if (displayEl) displayEl.textContent = 'No Timer';
            } else {
                container.classList.add('hidden');
                if (promptEl) promptEl.classList.remove('hidden');
            }
        }

        function renderCollectedAnswers(collectedAnswers, allPlayers, turnOrder, currentTurnPlayerId, gameMode) {
            var container = document.getElementById('collected-answers');
            if (!container) return;

            var isBlind = gameMode === 'blind';
            var isTeam = gameMode === 'team';

            var answerMap = {};
            collectedAnswers.forEach(function(ca) { answerMap[ca.playerId] = ca; });

            var orderedPlayers = turnOrder && turnOrder.length > 0 ? turnOrder : allPlayers;

            // Balance multi-row layouts symmetrically while growing from center
            container.classList.remove('max-w-[68rem]', 'max-w-[88rem]', 'max-w-[108rem]');
            if (orderedPlayers.length === 6) {
                container.classList.add('max-w-[68rem]');
            } else if (orderedPlayers.length === 7 || orderedPlayers.length === 8) {
                container.classList.add('max-w-[88rem]');
            } else {
                container.classList.add('max-w-[108rem]');
            }

            container.innerHTML = orderedPlayers.map(function(player, index) {
                var collected = answerMap[player.id];
                var isCurrent = !isBlind && player.id === currentTurnPlayerId;
                var contrastColor = getContrastColor(player.color);
                var footerLabel = isBlind ? 'Blind Entry' : ((isTeam ? 'Team #' : 'Turn #') + (index + 1));

                if (collected) {
                    var isNoAnswer = Boolean(collected.noAnswer) || collected.answerText === 'Timed Out';
                    if (isNoAnswer) {
                        return '<div class="w-[20.5rem] min-h-[10.5rem] fx-card p-[1.25rem] flex flex-col justify-between gap-[0.8rem] border-friction/55 bg-[#2a1219]">' +
                            '<div class="flex items-center justify-between">' +
                                '<span class="px-[0.65rem] py-[0.2rem] rounded-[0.35rem] text-[0.9rem] font-extrabold uppercase tracking-wide" style="background-color:' + player.color + ';color:' + contrastColor + '">' + escapeHtml(player.name) + '</span>' +
                                '<span class="fx-tabular text-[0.8rem] font-bold text-friction">NO ANSWER</span>' +
                            '</div>' +
                            '<div class="text-[1.45rem] font-extrabold text-friction/90 leading-tight">No Answer Provided</div>' +
                            '<div class="fx-tabular text-[0.75rem] text-slate-400">' + footerLabel + '</div>' +
                        '</div>';
                    }

                    if (collected.hidden) {
                        return '<div class="w-[20.5rem] min-h-[10.5rem] fx-card p-[1.25rem] flex flex-col justify-between gap-[0.8rem] border-safe/50 bg-safe/[0.06]">' +
                            '<div class="flex items-center justify-between">' +
                                '<span class="px-[0.65rem] py-[0.2rem] rounded-[0.35rem] text-[0.9rem] font-extrabold uppercase tracking-wide" style="background-color:' + player.color + ';color:' + contrastColor + '">' + escapeHtml(player.name) + '</span>' +
                                '<span class="fx-tabular text-[0.8rem] font-bold text-safe">✓ LOCKED IN</span>' +
                            '</div>' +
                            '<div class="text-[1.45rem] font-extrabold text-safe tracking-wider uppercase">Hidden Until Reveal</div>' +
                            '<div class="fx-tabular text-[0.75rem] text-slate-400">' + footerLabel + '</div>' +
                        '</div>';
                    }

                    return '<div class="w-[20.5rem] min-h-[10.5rem] fx-card p-[1.25rem] flex flex-col justify-between gap-[0.8rem] border-white/20">' +
                        '<div class="flex items-center justify-between">' +
                            '<span class="px-[0.65rem] py-[0.2rem] rounded-[0.35rem] text-[0.9rem] font-extrabold uppercase tracking-wide" style="background-color:' + player.color + ';color:' + contrastColor + '">' + escapeHtml(player.name) + '</span>' +
                            '<span class="fx-tabular text-[0.8rem] font-bold text-safe">LOCKED</span>' +
                        '</div>' +
                        '<div class="text-[1.7rem] font-extrabold text-white leading-tight break-words">' + escapeHtml(collected.answerText) + '</div>' +
                        '<div class="fx-tabular text-[0.75rem] text-slate-400">' + footerLabel + '</div>' +
                    '</div>';
                } else {
                    var borderClass = (isCurrent || isBlind) ? 'border-signal bg-signal/[0.07]' : 'border-white/14';
                    var statusText = isBlind ? 'ANSWERING' : (isCurrent ? 'UP NOW' : 'WAIT');
                    var bodyText = (isCurrent || isBlind) ? 'Thinking...' : 'Waiting...';
                    return '<div class="w-[20.5rem] min-h-[10.5rem] fx-card p-[1.25rem] flex flex-col justify-between gap-[0.8rem] ' + borderClass + '">' +
                        '<div class="flex items-center justify-between">' +
                            '<span class="px-[0.65rem] py-[0.2rem] rounded-[0.35rem] text-[0.9rem] font-extrabold uppercase tracking-wide" style="background-color:' + player.color + ';color:' + contrastColor + '">' + player.name + '</span>' +
                            '<span class="fx-tabular text-[0.8rem] font-bold ' + ((isCurrent || isBlind) ? 'text-signal' : 'text-slate-400') + '">' + statusText + '</span>' +
                        '</div>' +
                        '<div class="text-[1.4rem] font-semibold ' + ((isCurrent || isBlind) ? 'text-slate-300' : 'text-slate-400') + '">' + bodyText + '</div>' +
                        '<div class="fx-tabular text-[0.75rem] text-slate-500">' + footerLabel + '</div>' +
                    '</div>';
                }
            }).join('');
        }

        var currentConfig = initialState.config || {
            topAnswersCount: 10,
            frictionPenalty: -5,
            notOnListPenalty: -3,
            doubleMultiplier: 2,
            doublesPerPlayer: 1,
            maxAnswersPerCategory: 15
        };

        function renderRevealGrid(category, revealedAnswers, currentSlide, state) {
            var slideKey = (state ? state.currentRound : '') + ':' + currentSlide;
            var offListForKey = (state && Array.isArray(state.offListAnswers)) ? state.offListAnswers : [];
            var revealFingerprint = slideKey + '|' + JSON.stringify(revealedAnswers) + '|' + JSON.stringify(offListForKey);
            if (revealFingerprint === lastRevealFingerprint) {
                return;
            }
            var shouldAnimateLatest = currentSlide > 0 && slideKey !== lastAnimatedSlideKey;
            lastRevealFingerprint = revealFingerprint;
            lastAnimatedSlideKey = slideKey;

            var revealedMap = {};
            revealedAnswers.forEach(function(ra) { revealedMap[ra.position] = ra; });

            var topCount = currentConfig.topAnswersCount;
            var maxAnswers = currentConfig.maxAnswersPerCategory;
            var doubleMultiplier = currentConfig.doubleMultiplier;
            var categoryAnswers = (category && category.answers) ? category.answers : null;

            // Top 10: Uniform default matte card contrast; visual pull comes from
            // solid card-face + filled rank badge vs. hatched card-back, latest-reveal top bar, and player-color bottom accent
            var top10Html = '';
            for (var i = 1; i <= topCount; i++) {
                var fallbackAnswer = categoryAnswers ? categoryAnswers.find(function(a) { return a.position === i; }) : null;
                var revealed = revealedMap[i];
                var cardData = revealed || fallbackAnswer;
                var isRevealed = i <= currentSlide;
                var isLatest = i === currentSlide;

                if (cardData || !categoryAnswers) {
                    if (isRevealed && cardData) {
                        var hasPlayers = revealed && revealed.players && revealed.players.length > 0;
                        var playersHtml = '';
                        var playerAccentBar = '';
                        if (hasPlayers) {
                            playersHtml = '<div class="flex flex-wrap gap-[0.35rem] pt-[0.3rem]">';
                            revealed.players.forEach(function(p) {
                                var contrast = getContrastColor(p.color);
                                playersHtml += '<span class="inline-flex items-center gap-[0.3rem] px-[0.65rem] py-[0.2rem] rounded-[0.3rem] text-[0.8rem] font-extrabold uppercase tracking-wide" style="background-color:' + p.color + ';color:' + contrast + '">' +
                                    p.name + (p.doubled ? ' · ' + doubleMultiplier + '×' : '') +
                                '</span>';
                            });
                            playersHtml += '</div>';

                            var accentStyle = revealed.players.length === 1
                                ? 'background-color:' + revealed.players[0].color
                                : 'background:linear-gradient(90deg,' + revealed.players.map(function(p) { return p.color; }).join(',') + ')';
                            playerAccentBar = '<div class="absolute bottom-0 left-0 right-0 h-[3px]" style="' + accentStyle + '"></div>';
                        } else {
                            playersHtml = '<div class="min-h-[1.5rem]"></div>';
                        }

                        var tileBorder = isLatest
                            ? (shouldAnimateLatest ? 'border-white/35 animate-card-reveal' : 'border-white/35')
                            : 'border-white/20';

                        top10Html += '<div class="relative overflow-hidden rounded-[0.55rem] bg-surface border p-[1.05rem] min-h-[8.2rem] flex flex-col justify-between ' + tileBorder + '">' +
                            '<div class="flex items-center justify-between gap-[0.4rem]">' +
                                '<span class="fx-tabular text-[0.9rem] font-extrabold px-[0.5rem] py-[0.1rem] rounded-[0.3rem] bg-white text-canvas">#' + i + '</span>' +
                                '<span class="fx-tabular text-[0.95rem] font-extrabold px-[0.45rem] py-[0.1rem] rounded-[0.3rem] bg-safe/15 text-safe border border-safe/35">+' + cardData.points + '</span>' +
                            '</div>' +
                            '<div>' +
                                '<div class="text-[1.45rem] font-bold text-white leading-snug">' + cardData.text + '</div>' +
                                (cardData.stat ? '<div class="fx-tabular text-[0.82rem] text-slate-400 mt-[0.15rem]">' + cardData.stat + '</div>' : '') +
                            '</div>' +
                            playersHtml +
                            playerAccentBar +
                        '</div>';
                    } else {
                        top10Html += '<div class="fx-card-back p-[1.05rem] min-h-[8.2rem] flex flex-col items-center justify-center text-center gap-[0.35rem]">' +
                            '<span class="fx-tabular text-[1.45rem] font-extrabold px-[0.75rem] py-[0.15rem] rounded-[0.35rem] border border-white/25 text-slate-300">#' + i + '</span>' +
                            '<span class="fx-tabular text-[0.7rem] text-slate-400 uppercase tracking-[0.16em]">Unrevealed</span>' +
                        '</div>';
                    }
                }
            }
            document.getElementById('reveal-top10').innerHTML = top10Html;

            // Friction Zone (#11-#15): Uniform solid matte crimson contrast (hatched card-back vs solid face + filled rank pill)
            var hasFriction = (state && typeof state.hasFrictionAnswers === 'boolean')
                ? state.hasFrictionAnswers
                : Boolean(categoryAnswers && categoryAnswers.some(function(a) { return a.position > topCount; }));
            var maxSlot = (state && state.maxAnswerPosition)
                ? Math.min(maxAnswers, state.maxAnswerPosition)
                : maxAnswers;
            var frictionZone = document.getElementById('friction-zone');

            if (hasFriction) {
                frictionZone.classList.remove('hidden');
                var frictionHtml = '';
                for (var i = topCount + 1; i <= maxSlot; i++) {
                    var fallbackAnswer = categoryAnswers ? categoryAnswers.find(function(a) { return a.position === i; }) : null;
                    var revealed = revealedMap[i];
                    var cardData = revealed || fallbackAnswer;
                    var isRevealed = i <= currentSlide;
                    var isLatest = i === currentSlide;

                    if (cardData || !categoryAnswers) {
                        if (isRevealed && cardData) {
                            var hasPlayers = revealed && revealed.players && revealed.players.length > 0;
                            var playersHtml = '';
                            var playerAccentBar = '';
                            if (hasPlayers) {
                                playersHtml = '<div class="flex flex-wrap gap-[0.35rem] pt-[0.25rem]">';
                                revealed.players.forEach(function(p) {
                                    var contrast = getContrastColor(p.color);
                                    playersHtml += '<span class="inline-flex items-center gap-[0.3rem] px-[0.65rem] py-[0.2rem] rounded-[0.3rem] text-[0.8rem] font-extrabold uppercase tracking-wide" style="background-color:' + p.color + ';color:' + contrast + '">' +
                                        p.name + (p.doubled ? ' · ' + doubleMultiplier + '×' : '') +
                                    '</span>';
                                });
                                playersHtml += '</div>';

                                var accentStyle = revealed.players.length === 1
                                    ? 'background-color:' + revealed.players[0].color
                                    : 'background:linear-gradient(90deg,' + revealed.players.map(function(p) { return p.color; }).join(',') + ')';
                                playerAccentBar = '<div class="absolute bottom-0 left-0 right-0 h-[3px]" style="' + accentStyle + '"></div>';
                            } else {
                                playersHtml = '<div class="min-h-[1.4rem]"></div>';
                            }

                            var fricTile = isLatest
                                ? (shouldAnimateLatest ? 'border-friction/85 animate-card-reveal' : 'border-friction/85')
                                : 'border-friction/60';

                            frictionHtml += '<div class="relative overflow-hidden rounded-[0.55rem] bg-[#2a1219] border p-[0.95rem] min-h-[6.2rem] flex flex-col justify-between ' + fricTile + '">' +
                                '<div class="flex items-center justify-between gap-[0.4rem]">' +
                                    '<span class="fx-tabular text-[0.85rem] font-extrabold px-[0.45rem] py-[0.1rem] rounded-[0.3rem] bg-friction text-white">#' + i + '</span>' +
                                    '<span class="fx-tabular text-[0.9rem] font-extrabold text-friction">' + cardData.points + '</span>' +
                                '</div>' +
                                '<div>' +
                                    '<div class="text-[1.2rem] font-bold text-white leading-snug">' + cardData.text + '</div>' +
                                    (cardData.stat ? '<div class="fx-tabular text-[0.78rem] text-rose-200/75 mt-[0.15rem]">' + cardData.stat + '</div>' : '') +
                                '</div>' +
                                playersHtml +
                                playerAccentBar +
                            '</div>';
                        } else {
                            frictionHtml += '<div class="fx-friction-unrevealed p-[0.95rem] min-h-[6.2rem] flex flex-col items-center justify-center text-center gap-[0.3rem]">' +
                                '<span class="fx-tabular text-[1.25rem] font-extrabold px-[0.65rem] py-[0.1rem] rounded-[0.3rem] border border-friction/60 text-friction">#' + i + '</span>' +
                                '<span class="fx-tabular text-[0.68rem] text-friction/80 uppercase tracking-[0.16em]">Friction</span>' +
                            '</div>';
                        }
                    }
                }
                document.getElementById('reveal-friction').innerHTML = frictionHtml;
            } else {
                frictionZone.classList.add('hidden');
            }

            // Show Off-List answers once all list slots are revealed (crucial for Blind Mode!)
            var offListWrap = document.getElementById('reveal-offlist-wrap');
            var offListEl = document.getElementById('reveal-offlist');
            var offList = (state && Array.isArray(state.offListAnswers)) ? state.offListAnswers : [];
            var allSlotsRevealed = currentSlide >= (hasFriction ? maxSlot : topCount);
            if (offListWrap && offListEl) {
                if (allSlotsRevealed && offList.length > 0) {
                    offListWrap.classList.remove('hidden');
                    offListEl.innerHTML = offList.map(function(item) {
                        var contrast = getContrastColor(item.playerColor);
                        var isNoAnswer = Boolean(item.noAnswer) || !item.answerText || item.answerText === 'Timed Out';
                        var answerHtml = isNoAnswer
                            ? '<span class="text-[1.05rem] italic text-slate-400">No Answer Provided</span>'
                            : '<span class="text-[1.05rem] font-semibold text-slate-200">&ldquo;' + escapeHtml(item.answerText) + '&rdquo;</span>';
                        return '<div class="fx-subcard px-[1rem] py-[0.55rem] flex items-center gap-[0.75rem] border-white/15">' +
                            '<span class="px-[0.55rem] py-[0.15rem] rounded-[0.3rem] text-[0.8rem] font-extrabold uppercase tracking-wide" style="background-color:' + item.playerColor + ';color:' + contrast + '">' +
                                escapeHtml(item.playerName) + (item.doubled ? ' · ' + doubleMultiplier + '×' : '') +
                            '</span>' +
                            answerHtml +
                            '<span class="fx-tabular text-[0.95rem] font-extrabold text-friction">' + item.points + '</span>' +
                        '</div>';
                    }).join('');
                } else {
                    offListWrap.classList.add('hidden');
                }
            }
        }

        function renderScores(playerList, title) {
            document.getElementById('scores-title').textContent = title;
            var container = document.getElementById('scores-container');
            var sorted = playerList.slice().sort(function(a, b) { return b.total_score - a.total_score; });

            container.innerHTML = sorted.map(function(p, i) {
                var contrast = getContrastColor(p.color);
                var isLeader = i === 0;
                var borderClass = isLeader ? 'border-gold bg-surface-elev' : 'border-white/10 bg-surface';

                return '<div class="rounded-[0.625rem] border p-[2.2rem] flex flex-col items-center justify-center min-w-[16rem] ' + borderClass + '">' +
                    '<span class="fx-tabular text-[0.9rem] font-bold uppercase tracking-[0.14em] mb-[0.9rem] ' + (isLeader ? 'text-gold' : 'text-slate-500') + '">' + (isLeader ? '★ Leader' : '#' + (i + 1)) + '</span>' +
                    '<div class="text-[1.5rem] font-extrabold uppercase tracking-wide px-[1.2rem] py-[0.4rem] rounded-[0.4rem] mb-[1.2rem]" style="background-color:' + p.color + ';color:' + contrast + '">' + p.name + '</div>' +
                    '<div class="fx-tabular text-[5.5rem] font-extrabold text-white leading-none mb-[0.4rem]">' + p.total_score + '</div>' +
                    '<div class="fx-kicker !text-[0.8rem]">Points</div>' +
                '</div>';
            }).join('');
        }

        function renderFinalScores(playerList, gameStats) {
            var container = document.getElementById('final-scores-container');
            var sorted = playerList.slice().sort(function(a, b) { return b.total_score - a.total_score; });
            var hasAwards = gameStats && Array.isArray(gameStats.awards) && gameStats.awards.length > 0;
            var cardPad = hasAwards ? 'p-[1.6rem] min-w-[14.5rem]' : 'p-[2.4rem] min-w-[18rem]';
            var scoreSize = hasAwards ? 'text-[4.6rem]' : 'text-[6.5rem]';

            container.innerHTML = sorted.map(function(p, i) {
                var contrast = getContrastColor(p.color);
                var place = i === 0 ? '1st Place' : i === 1 ? '2nd Place' : i === 2 ? '3rd Place' : (i + 1) + 'th Place';
                var isFirst = i === 0;
                var borderClass = isFirst ? 'border-gold bg-surface-elev' : 'border-white/10 bg-surface';

                return '<div class="rounded-[0.625rem] border ' + cardPad + ' flex flex-col items-center justify-center ' + borderClass + '">' +
                    '<div class="fx-tabular text-[1rem] font-extrabold uppercase tracking-[0.18em] mb-[0.7rem] ' + (isFirst ? 'text-gold' : 'text-slate-500') + '">' + place + '</div>' +
                    '<div class="text-[1.45rem] font-extrabold uppercase tracking-wide px-[1.1rem] py-[0.35rem] rounded-[0.4rem] mb-[0.9rem]" style="background-color:' + p.color + ';color:' + contrast + '">' + escapeHtml(p.name) + '</div>' +
                    '<div class="fx-tabular ' + scoreSize + ' font-extrabold text-white leading-none mb-[0.3rem]">' + p.total_score + '</div>' +
                    '<div class="fx-kicker !text-[0.8rem]">Final Score</div>' +
                '</div>';
            }).join('');

            var awardsWrap = document.getElementById('final-awards-wrap');
            var awardsContainer = document.getElementById('final-awards-container');
            if (awardsWrap && awardsContainer) {
                if (hasAwards) {
                    awardsWrap.classList.remove('hidden');
                    awardsContainer.innerHTML = gameStats.awards.slice(0, 4).map(function(a) {
                        var toneCard = a.tone === 'gold'
                            ? 'bg-[#231d0f] border-gold/45'
                            : (a.tone === 'friction'
                                ? 'bg-[#2a1219] border-friction/50'
                                : (a.tone === 'safe' ? 'bg-safe/[0.08] border-safe/35' : 'bg-signal/[0.08] border-signal/35'));
                        var toneText = a.tone === 'gold'
                            ? 'text-gold'
                            : (a.tone === 'friction' ? 'text-friction' : (a.tone === 'safe' ? 'text-safe' : 'text-signal'));
                        return '<div class="rounded-[0.55rem] border px-[1.2rem] py-[0.9rem] w-[23rem] text-left space-y-[0.35rem] ' + toneCard + '">' +
                            '<div class="flex items-center justify-between gap-[0.5rem]">' +
                                '<span class="fx-tabular text-[0.75rem] font-extrabold uppercase tracking-[0.12em] ' + toneText + '">' + escapeHtml(a.title) + '</span>' +
                                '<span class="fx-tabular text-[0.85rem] font-extrabold ' + toneText + '">' + escapeHtml(a.stat) + '</span>' +
                            '</div>' +
                            '<div class="flex items-center gap-[0.5rem]">' +
                                '<span class="w-[0.65rem] h-[0.65rem] rounded-full shrink-0" style="background-color:' + a.color + '"></span>' +
                                '<span class="text-[1.25rem] font-extrabold text-white truncate">' + escapeHtml(a.winner) + '</span>' +
                            '</div>' +
                            '<p class="text-[0.88rem] text-slate-300 leading-snug">' + escapeHtml(a.detail) + '</p>' +
                        '</div>';
                    }).join('');
                } else {
                    awardsWrap.classList.add('hidden');
                }
            }
        }

        function renderLobbyPlayers(playerList, gameMode) {
            var container = document.getElementById('lobby-players');
            var countEl = document.getElementById('lobby-player-count');
            var headingEl = document.getElementById('lobby-roster-heading');
            if (!container) return;

            var isTeam = gameMode === 'team';
            if (headingEl) {
                headingEl.textContent = isTeam ? 'Teams' : 'Players';
            }

            if (isTeam) {
                var totalMembers = playerList.reduce(function(sum, p) { return sum + (p.member_count || 0); }, 0);
                if (countEl) {
                    countEl.textContent = playerList.length + (playerList.length === 1 ? ' Team · ' : ' Teams · ') + totalMembers;
                }
                if (playerList.length === 0) {
                    container.innerHTML = '<p class="text-slate-500 text-center py-[3rem] text-[1.4rem]">Waiting for teams...</p>';
                    return;
                }
                container.innerHTML = playerList.map(function(p) {
                    var cnt = p.member_count || 0;
                    var badgeClass = cnt > 0 ? 'bg-safe/10 text-safe border-safe/35' : 'bg-surface text-slate-500 border-white/10';
                    return '<div class="fx-subcard px-[1.2rem] py-[0.95rem] flex items-center gap-[1rem]">' +
                        '<span class="w-[1rem] h-[1rem] rounded-full shrink-0" style="background-color:' + p.color + '"></span>' +
                        '<span class="text-[1.75rem] font-bold text-white truncate">' + p.name + '</span>' +
                        '<span class="ml-auto fx-tabular px-[0.75rem] py-[0.3rem] rounded-[0.35rem] text-[0.85rem] font-bold uppercase tracking-wider border ' + badgeClass + '">' + cnt + (cnt === 1 ? ' player' : ' players') + '</span>' +
                    '</div>';
                }).join('');
                return;
            }

            var connectedCount = playerList.filter(function(p) { return p.is_connected; }).length;
            if (countEl) {
                countEl.textContent = connectedCount + '/' + playerList.length;
            }

            if (playerList.length === 0) {
                container.innerHTML = '<p class="text-slate-500 text-center py-[3rem] text-[1.4rem]">Waiting for players to join...</p>';
                return;
            }

            container.innerHTML = playerList.map(function(p) {
                var statusText = p.is_gm_created ? 'GM' : (p.is_connected ? 'Joined' : 'Wait');
                var badgeClass = p.is_gm_created
                    ? 'bg-surface text-slate-400 border-white/10'
                    : (p.is_connected ? 'bg-safe/10 text-safe border-safe/35' : 'bg-surface text-slate-500 border-white/10');
                var opacityClass = (p.is_connected || p.is_gm_created) ? '' : 'opacity-45';

                return '<div class="fx-subcard px-[1.2rem] py-[0.95rem] flex items-center gap-[1rem] ' + opacityClass + '">' +
                    '<span class="w-[1rem] h-[1rem] rounded-full shrink-0" style="background-color:' + p.color + '"></span>' +
                    '<span class="text-[1.75rem] font-bold text-white truncate">' + p.name + '</span>' +
                    '<span class="ml-auto fx-tabular px-[0.75rem] py-[0.3rem] rounded-[0.35rem] text-[0.8rem] font-bold uppercase tracking-wider border ' + badgeClass + '">' + statusText + '</span>' +
                '</div>';
            }).join('');
        }

        function handleStateUpdate(state) {
            if (state.config) {
                currentConfig = state.config;
            }

            if (state.gameStatus === 'draft' || state.gameStatus === 'ready') {
                if (phaseLabel) phaseLabel.textContent = 'Lobby';
                renderLobbyPlayers(state.players || [], state.gameMode);
                showSlide('lobby');
                scoreboardOverlay.classList.add('hidden');
                return;
            }

            if (state.showJoinOverlay) {
                if (phaseLabel) phaseLabel.textContent = 'Join / Reconnect';
                renderLobbyPlayers(state.players || [], state.gameMode);
                showSlide('lobby');
                scoreboardOverlay.classList.add('hidden');
                return;
            }

            if (state.gameStatus === 'completed') {
                if (phaseLabel) phaseLabel.textContent = 'Final Standings';
                showSlide('gameover');
                renderFinalScores(state.players || [], state.gameStats || null);
                scoreboardOverlay.classList.add('hidden');
                return;
            }

            if (state.showRules) {
                if (phaseLabel) phaseLabel.textContent = 'Rules';
                showSlide('rules');
                scoreboardOverlay.classList.add('hidden');
                return;
            }

            var roundNum = state.currentRound;
            var effectiveTotalRounds = state.totalRounds || totalRounds;
            var category = categories[roundNum] || categories[String(roundNum)] || null;
            var catTitle = state.categoryTitle || (category ? category.title : '');
            var catAttribution = (state.categoryAttribution !== undefined && state.categoryAttribution !== null)
                ? state.categoryAttribution
                : (category ? (category.attribution || '') : '');
            var catDescription = (state.categoryDescription !== undefined && state.categoryDescription !== null)
                ? state.categoryDescription
                : (category ? (category.description || '') : '');

            function updateMeta(wrapId, attrId, descId) {
                var wrap = document.getElementById(wrapId);
                var attrEl = document.getElementById(attrId);
                var descEl = document.getElementById(descId);
                var hasAttr = Boolean(catAttribution && catAttribution.trim().length > 0);
                var hasDesc = Boolean(catDescription && catDescription.trim().length > 0);
                if (attrEl) {
                    attrEl.textContent = hasAttr ? catAttribution : '';
                    attrEl.classList.toggle('hidden', !hasAttr);
                }
                if (descEl) {
                    descEl.textContent = hasDesc ? catDescription : '';
                    descEl.classList.toggle('hidden', !hasDesc);
                }
                if (wrap) {
                    wrap.classList.toggle('hidden', !hasAttr && !hasDesc);
                }
            }

            if (!catTitle && !category && !state.roundStatus) {
                showSlide('lobby');
                if (scoreboardOverlay) scoreboardOverlay.classList.add('hidden');
                return;
            }

            switch (state.roundStatus) {
                case 'intro':
                    if (phaseLabel) phaseLabel.textContent = 'Round ' + state.currentRound + ' of ' + effectiveTotalRounds + ' · Intro';
                    document.getElementById('round-number').textContent = 'Round ' + state.currentRound + ' of ' + effectiveTotalRounds;
                    document.getElementById('category-title').textContent = catTitle;
                    var introAttrWrap = document.getElementById('category-attribution-wrap');
                    var introAttrEl = document.getElementById('category-attribution');
                    var introDescEl = document.getElementById('category-description');
                    if (introAttrWrap && introAttrEl) {
                        introAttrEl.textContent = catAttribution || '';
                        introAttrWrap.classList.toggle('hidden', !catAttribution);
                    }
                    if (introDescEl) {
                        introDescEl.textContent = catDescription || '';
                        introDescEl.classList.toggle('hidden', !catDescription);
                    }
                    showSlide('intro');
                    scoreboardOverlay.classList.add('hidden');
                    break;

                case 'collecting':
                    if (phaseLabel) phaseLabel.textContent = 'Round ' + state.currentRound + ' of ' + effectiveTotalRounds + ' · Collecting';
                    document.getElementById('collecting-round').textContent = state.currentRound;
                    document.getElementById('collecting-category').textContent = catTitle;
                    updateMeta('collecting-meta', 'collecting-attribution', 'collecting-description');

                    var turnOrderEl = document.getElementById('turn-order');
                    if (state.gameMode !== 'blind' && state.turnOrder && state.turnOrder.length > 0) {
                        turnOrderEl.classList.remove('hidden');
                        renderTurnOrder(state.turnOrder, state.currentTurnPlayerId);
                    } else {
                        turnOrderEl.classList.add('hidden');
                    }

                    updateTurnDisplay(state);
                    renderCollectedAnswers(state.collectedAnswers || [], state.players || [], state.turnOrder, state.currentTurnPlayerId, state.gameMode);
                    showSlide('collecting');
                    scoreboardOverlay.classList.add('hidden');
                    break;

                case 'revealing':
                case 'friction':
                    if (phaseLabel) phaseLabel.textContent = 'Round ' + state.currentRound + ' of ' + effectiveTotalRounds + ' · Reveal';
                    document.getElementById('reveal-round').textContent = state.currentRound;
                    document.getElementById('reveal-category').textContent = catTitle;
                    updateMeta('reveal-meta', 'reveal-attribution', 'reveal-description');
                    renderRevealGrid(category, state.revealedAnswers || [], state.currentSlide, state);
                    showSlide('reveal');
                    scoreboardOverlay.classList.add('hidden');
                    break;

                case 'scoring':
                    if (phaseLabel) phaseLabel.textContent = 'Round ' + state.currentRound + ' of ' + effectiveTotalRounds + ' · Scores';
                    showSlide('scores');
                    updateScoreboard(state.players || []);
                    renderScores(state.players || [], 'Round ' + state.currentRound + ' Complete');
                    scoreboardOverlay.classList.remove('hidden');
                    break;
            }
        }

        function showGameNotFound() {
            window.location.href = '{{ route("games.present.not-found", ["code" => $game->join_code]) }}';
        }

        var isGameActive = initialState.gameStatus === 'playing';
        var pollingInterval = null;

        const urlParams = new URLSearchParams(window.location.search);
        const isTestMode = urlParams.has('dusk_test');

        if (!isTestMode) {
            channel.onmessage = function(event) {
                if (event.data && event.data.type === 'request-state') return;
                if (event.data && event.data.type === 'reset') {
                    window.location.reload();
                    return;
                }
                if (event.data && event.data.type === 'deleted') {
                    showGameNotFound();
                    return;
                }
                if (event.data && event.data.gameStatus === 'playing' && !isGameActive) {
                    isGameActive = true;
                    if (pollingInterval) {
                        clearInterval(pollingInterval);
                        pollingInterval = null;
                    }
                }
                handleStateUpdate(event.data);
            };

            let echoInitAttempts = 0;
            function setupEchoListener() {
                if (window.Echo) {
                    window.Echo.channel('game.' + gameId)
                        .listen('.state.updated', function(data) {
                            if (data && data.gameStatus === 'playing' && !isGameActive) {
                                isGameActive = true;
                                if (pollingInterval) {
                                    clearInterval(pollingInterval);
                                    pollingInterval = null;
                                }
                            }
                            handleStateUpdate(data);
                        })
                        .listen('.game.deleted', function() {
                            showGameNotFound();
                        });
                } else if (echoInitAttempts < 50) {
                    echoInitAttempts++;
                    setTimeout(setupEchoListener, 100);
                }
            }
            setupEchoListener();

            channel.postMessage({ type: 'request-state' });
        }

        if (!isGameActive && !isTestMode) {
            pollingInterval = setInterval(function() {
                channel.postMessage({ type: 'request-state' });
            }, 2000);
        }

        if (initialState.gameStatus === 'playing' || initialState.gameStatus === 'completed') {
            handleStateUpdate(initialState);
        } else {
            handleStateUpdate({
                gameId: initialState.gameId,
                gameMode: initialState.gameMode,
                gameStatus: 'draft',
                joinCode: initialState.joinCode,
                playerCount: initialState.playerCount,
                players: initialState.players
            });
        }
    </script>
</x-layouts.presentation>
