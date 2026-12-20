<x-layouts.app title="Select Player - {{ $game->name }}">
    <div class="min-h-[calc(100vh-3.5rem)] flex items-center justify-center px-4 pt-6 pb-16 sm:py-8">
        <div class="w-full max-w-sm fx-card p-6 space-y-5">
            <div class="text-center pb-4 border-b border-white/10">
                <div class="flex items-center justify-center gap-1.5 mb-2 flex-wrap">
                    <span class="fx-badge bg-surface-elev text-signal border border-white/10">CODE {{ $game->join_code }}</span>
                    @if($game->isTeamMode())
                        <span class="fx-badge bg-signal/15 text-signal border border-signal/35">Team Mode</span>
                    @elseif($game->isBlindMode())
                        <span class="fx-badge bg-gold/15 text-gold border border-gold/35">Blind Mode</span>
                    @endif
                    @if(!$canRegister)
                        <span class="fx-badge bg-gold/15 text-gold border border-gold/40">In Progress</span>
                    @endif
                </div>
                <h1 class="font-display font-extrabold tracking-tight text-2xl text-white leading-tight">{{ $game->name }}</h1>
                <p class="text-xs text-slate-400 mt-1">
                    @if(!$canRegister)
                        Rejoin an existing seat or switch devices below
                    @elseif($game->isTeamMode())
                        Enter your name and pick a team to join
                    @else
                        Claim your seat or register as a new player
                    @endif
                </p>
            </div>

            @if(!empty($isGameFull))
                <div class="bg-[#231d0f] border border-gold/45 rounded-lg px-3.5 py-3 text-left space-y-1">
                    <p class="text-xs font-extrabold uppercase tracking-wider text-gold">In-Progress Game Is Full</p>
                    <p class="text-xs text-slate-200 leading-relaxed">
                        All players are currently connected. If you're switching devices, pick your seat below to rejoin — or ask the host to open <strong class="text-white">Show Join QR</strong> for a new player.
                    </p>
                </div>
            @endif

            @if($game->isTeamMode())
                @if(isset($claimableMembers) && $claimableMembers->isNotEmpty())
                    <div class="space-y-2">
                        <p class="fx-kicker">Claim Your Name</p>
                        @foreach($claimableMembers as $member)
                            <form method="POST" action="{{ route('player.claim', $game->join_code) }}">
                                @csrf
                                <input type="hidden" name="team_member_id" value="{{ $member->id }}">
                                <button type="submit"
                                        class="w-full fx-subcard px-3.5 py-2.5 hover:border-signal/60 hover:bg-surface-hover transition flex items-center justify-between gap-2 cursor-pointer">
                                    <div class="flex items-center gap-2.5 min-w-0">
                                        @if($member->team)
                                            <span class="w-3 h-3 rounded-full shrink-0" style="background-color: {{ $member->team->color }}"></span>
                                        @endif
                                        <div class="text-left min-w-0">
                                            <span class="block text-sm font-bold text-white truncate">{{ $member->name }}</span>
                                            @if($member->team)
                                                <span class="block text-[11px] text-slate-400 truncate">{{ $member->team->name }}</span>
                                            @endif
                                        </div>
                                    </div>
                                    <span class="fx-tabular text-[11px] font-bold uppercase text-signal shrink-0">
                                        {{ $member->session_token ? 'Reconnect' : 'Claim' }} &rarr;
                                    </span>
                                </button>
                            </form>
                        @endforeach
                        @error('team_member_id')
                            <p class="text-friction text-xs text-center mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    @if($canRegister)
                        <div class="relative py-1">
                            <div class="absolute inset-0 flex items-center">
                                <div class="w-full border-t border-white/10"></div>
                            </div>
                            <div class="relative flex justify-center">
                                <span class="px-2.5 bg-surface fx-kicker !text-[10px]">Or Join New</span>
                            </div>
                        </div>
                    @endif
                @endif

                @if($canRegister)
                    <form method="POST" action="{{ route('player.register', $game->join_code) }}" class="space-y-4">
                    @csrf
                    <div>
                        <label class="block fx-kicker mb-1.5">Your Name</label>
                        <input type="text"
                               name="name"
                               value="{{ old('name') }}"
                               placeholder="Enter your name"
                               maxlength="60"
                               autofocus
                               required
                               class="fx-input text-base font-semibold">
                        @error('name')
                            <p class="text-friction text-xs mt-1.5">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="space-y-2">
                        <label class="block fx-kicker">Choose Your Team</label>
                        <div class="space-y-2">
                            <label class="fx-subcard px-3.5 py-2.5 flex items-center justify-between gap-2.5 cursor-pointer hover:border-signal/60 transition has-[:checked]:border-signal has-[:checked]:bg-signal/[0.08]">
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <input type="radio" name="team_id" value="__auto__" checked class="text-signal bg-canvas border-white/30 focus:ring-0">
                                    <div class="min-w-0">
                                        <span class="block text-sm font-bold text-white">Auto-Assign Team</span>
                                        <span class="block text-[11px] text-slate-400">Balances team sizes automatically</span>
                                    </div>
                                </div>
                                <span class="fx-tabular text-[10px] font-bold uppercase text-signal shrink-0">Auto</span>
                            </label>

                            @foreach($teams as $team)
                                <label class="fx-subcard px-3.5 py-2.5 flex items-center justify-between gap-2.5 cursor-pointer hover:border-white/30 transition has-[:checked]:border-signal has-[:checked]:bg-signal/[0.08]">
                                    <div class="flex items-center gap-2.5 min-w-0">
                                        <input type="radio"
                                               name="team_id"
                                               value="{{ $team->id }}"
                                               {{ old('team_id') === $team->id ? 'checked' : '' }}
                                               class="text-signal bg-canvas border-white/30 focus:ring-0">
                                        <span class="w-3 h-3 rounded-full shrink-0" style="background-color: {{ $team->color }}"></span>
                                        <span class="text-sm font-bold text-white truncate">{{ $team->name }}</span>
                                    </div>
                                    <span class="fx-tabular text-[11px] font-bold text-slate-400 shrink-0">
                                        {{ $team->active_members_count ?? 0 }} {{ \Illuminate\Support\Str::plural('player', $team->active_members_count ?? 0) }}
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </div>

                        <button type="submit" class="fx-btn fx-btn-primary w-full !py-3 !text-sm">
                            Join Team &rarr;
                        </button>
                    </form>
                @else
                    @if(isset($connectedMembers) && $connectedMembers->isNotEmpty())
                        <div class="space-y-2">
                            <p class="fx-kicker">Switch Device / Rejoin As</p>
                            @foreach($connectedMembers as $member)
                                <form method="POST" action="{{ route('player.claim', $game->join_code) }}">
                                    @csrf
                                    <input type="hidden" name="team_member_id" value="{{ $member->id }}">
                                    <button type="submit"
                                            class="w-full fx-subcard px-3.5 py-2.5 hover:border-gold/60 hover:bg-surface-hover transition flex items-center justify-between gap-2 cursor-pointer">
                                        <div class="flex items-center gap-2.5 min-w-0">
                                            @if($member->team)
                                                <span class="w-3 h-3 rounded-full shrink-0" style="background-color: {{ $member->team->color }}"></span>
                                            @endif
                                            <div class="text-left min-w-0">
                                                <span class="block text-sm font-bold text-white truncate">{{ $member->name }}</span>
                                                @if($member->team)
                                                    <span class="block text-[11px] text-slate-400 truncate">{{ $member->team->name }}</span>
                                                @endif
                                            </div>
                                        </div>
                                        <span class="fx-tabular text-[11px] font-bold uppercase text-gold shrink-0">Rejoin &rarr;</span>
                                    </button>
                                </form>
                            @endforeach
                        </div>
                    @elseif(!isset($claimableMembers) || $claimableMembers->isEmpty())
                        <div class="fx-subcard p-4 text-center text-xs text-slate-300">
                            No existing seats to rejoin yet. Ask the host to open <strong class="text-white">Show Join QR</strong> to let new players join.
                        </div>
                    @endif
                @endif
            @else

            {{-- Disconnected players who can reconnect --}}
            @if($disconnectedPlayers->isNotEmpty())
                <div class="space-y-2">
                    <p class="fx-kicker !text-gold">Reconnect Seat</p>
                    @foreach($disconnectedPlayers as $player)
                        <form method="POST" action="{{ route('player.reconnect', $game->join_code) }}">
                            @csrf
                            <input type="hidden" name="player_id" value="{{ $player->id }}">
                            <button type="submit"
                                    class="w-full px-3.5 py-3 rounded-md border border-gold/40 bg-gold/10 hover:bg-gold/15 transition flex items-center justify-between cursor-pointer">
                                <div class="flex items-center gap-2.5">
                                    <span class="w-3 h-3 rounded-full shrink-0" style="background-color: {{ $player->color }}"></span>
                                    <span class="text-sm font-bold text-white">{{ $player->name }}</span>
                                </div>
                                <span class="fx-tabular text-[11px] font-bold uppercase text-gold">Reconnect &rarr;</span>
                            </button>
                        </form>
                    @endforeach
                </div>
            @endif

            {{-- GM-created players available to claim --}}
            @if($availablePlayers->isNotEmpty())
                <div class="space-y-2">
                    <p class="fx-kicker">Available Seats</p>
                    @foreach($availablePlayers as $player)
                        <form method="POST" action="{{ route('player.claim', $game->join_code) }}">
                            @csrf
                            <input type="hidden" name="player_id" value="{{ $player->id }}">
                            <button type="submit"
                                    class="w-full fx-subcard px-3.5 py-3 hover:border-signal/60 hover:bg-surface-hover transition flex items-center justify-between cursor-pointer">
                                <div class="flex items-center gap-2.5">
                                    <span class="w-3 h-3 rounded-full shrink-0" style="background-color: {{ $player->color }}"></span>
                                    <span class="text-sm font-bold text-white">{{ $player->name }}</span>
                                </div>
                                <span class="fx-tabular text-[11px] font-bold uppercase text-slate-400">Claim &rarr;</span>
                            </button>
                        </form>
                    @endforeach

                    @error('player_id')
                        <p class="text-friction text-xs text-center mt-2">{{ $message }}</p>
                    @enderror
                </div>
            @endif

            @if($canRegister)
                @if($availablePlayers->isNotEmpty() || $disconnectedPlayers->isNotEmpty())
                    <div class="relative py-1">
                        <div class="absolute inset-0 flex items-center">
                            <div class="w-full border-t border-white/10"></div>
                        </div>
                        <div class="relative flex justify-center">
                            <span class="px-2.5 bg-surface fx-kicker !text-[10px]">Or Join New</span>
                        </div>
                    </div>
                @endif

                @php
                    $usedColors = $game->players->filter(fn($p) => $p->isActive())->pluck('color')->map(fn($c) => strtoupper($c))->all();
                    $defaultColor = old('color', \App\Models\Player::nextAvailableColor($usedColors));
                @endphp

                <form method="POST" action="{{ route('player.register', $game->join_code) }}" class="space-y-3.5">
                    @csrf
                    <div>
                        <label class="block fx-kicker mb-1.5">Your Name &amp; Color</label>
                        <div class="flex gap-2">
                            <input type="text"
                                   name="name"
                                   value="{{ old('name') }}"
                                   placeholder="Enter your name"
                                   maxlength="255"
                                   autofocus
                                   class="fx-input flex-1 text-base font-semibold">
                            <input type="hidden" name="color" id="player-color-input" value="{{ $defaultColor }}">
                            <button type="button"
                                    id="player-color-trigger"
                                    title="Pick player color"
                                    class="w-11 h-11 shrink-0 cursor-pointer rounded-md border border-white/25 hover:border-white/50 bg-canvas p-1.5 transition">
                                <span id="player-color-swatch" class="block w-full h-full rounded-sm" style="background-color: {{ $defaultColor }}"></span>
                            </button>
                        </div>
                        @error('name')
                            <p class="text-friction text-xs mt-1.5">{{ $message }}</p>
                        @enderror
                    </div>

                    <button type="submit" class="fx-btn fx-btn-primary w-full !py-3 !text-sm">
                        Join Game &rarr;
                    </button>
                </form>

                <!-- Game-Themed 1-Click Color Picker Dialog -->
                <div id="player-color-modal" class="hidden fixed inset-0 z-[100] flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-label="Choose player color">
                    <div id="player-color-backdrop" class="fixed inset-0 bg-black/80"></div>
                    <div class="relative fx-card w-full max-w-xs overflow-hidden">
                        <div class="px-4 py-3 border-b border-white/10 bg-surface-elev flex items-center justify-between">
                            <div>
                                <p class="fx-kicker !text-[9px]">Identity</p>
                                <h2 class="fx-display text-lg text-white leading-none mt-0.5">Player Color</h2>
                            </div>
                            <button type="button" id="player-color-close" class="text-slate-400 hover:text-white text-xl leading-none cursor-pointer">&times;</button>
                        </div>
                        <div class="p-4">
                            <div class="grid grid-cols-4 gap-2.5">
                                @foreach(\App\Models\Player::COLOR_PALETTE as $hex => $label)
                                    @php $isUsed = in_array(strtoupper($hex), $usedColors, true); @endphp
                                    <button type="button"
                                            data-color-option="{{ $hex }}"
                                            title="{{ $label }}{{ $isUsed ? ' (In use)' : '' }}"
                                            class="color-option-btn group relative aspect-square rounded-md border border-white/20 hover:scale-105 hover:border-white transition cursor-pointer flex items-center justify-center"
                                            style="background-color: {{ $hex }}">
                                        <span class="color-check hidden w-5 h-5 rounded-full bg-canvas/85 text-white flex items-center justify-center">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/>
                                            </svg>
                                        </span>
                                        @if($isUsed)
                                            <span class="absolute bottom-1 right-1 w-2 h-2 rounded-full bg-canvas/90 ring-1 ring-white/70" title="In use by another player"></span>
                                        @endif
                                    </button>
                                @endforeach
                            </div>
                            <p class="text-[11px] text-slate-400 text-center mt-3">Click any color to save</p>
                        </div>
                    </div>
                </div>

                <script>
                    (function () {
                        var trigger = document.getElementById('player-color-trigger');
                        var modal = document.getElementById('player-color-modal');
                        var backdrop = document.getElementById('player-color-backdrop');
                        var closeBtn = document.getElementById('player-color-close');
                        var input = document.getElementById('player-color-input');
                        var swatch = document.getElementById('player-color-swatch');
                        if (!trigger || !modal) return;

                        function syncSelected() {
                            var current = (input.value || '').toUpperCase();
                            modal.querySelectorAll('.color-option-btn').forEach(function (btn) {
                                var hex = (btn.getAttribute('data-color-option') || '').toUpperCase();
                                var check = btn.querySelector('.color-check');
                                if (hex === current) {
                                    btn.classList.add('ring-2', 'ring-white', 'ring-offset-2', 'ring-offset-[#141925]');
                                    if (check) check.classList.remove('hidden');
                                } else {
                                    btn.classList.remove('ring-2', 'ring-white', 'ring-offset-2', 'ring-offset-[#141925]');
                                    if (check) check.classList.add('hidden');
                                }
                            });
                        }

                        function openModal() { syncSelected(); modal.classList.remove('hidden'); }
                        function closeModal() { modal.classList.add('hidden'); }

                        trigger.addEventListener('click', openModal);
                        backdrop.addEventListener('click', closeModal);
                        closeBtn.addEventListener('click', closeModal);
                        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeModal(); });

                        modal.querySelectorAll('.color-option-btn').forEach(function (btn) {
                            btn.addEventListener('click', function () {
                                var hex = btn.getAttribute('data-color-option');
                                input.value = hex;
                                swatch.style.backgroundColor = hex;
                                closeModal();
                            });
                        });
                    })();
                </script>
            @elseif(isset($connectedPlayers) && $connectedPlayers->isNotEmpty())
                <div class="space-y-2">
                    <p class="fx-kicker">Switch Device / Rejoin As</p>
                    @foreach($connectedPlayers as $player)
                        <form method="POST" action="{{ route('player.reconnect', $game->join_code) }}">
                            @csrf
                            <input type="hidden" name="player_id" value="{{ $player->id }}">
                            <button type="submit"
                                    class="w-full fx-subcard px-3.5 py-2.5 hover:border-gold/60 hover:bg-surface-hover transition flex items-center justify-between gap-2 cursor-pointer">
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <span class="w-3 h-3 rounded-full shrink-0" style="background-color: {{ $player->color }}"></span>
                                    <span class="text-sm font-bold text-white truncate">{{ $player->name }}</span>
                                </div>
                                <span class="fx-tabular text-[11px] font-bold uppercase text-gold shrink-0">Rejoin &rarr;</span>
                            </button>
                        </form>
                    @endforeach
                </div>
            @elseif($availablePlayers->isEmpty() && $disconnectedPlayers->isEmpty())
                <div class="fx-subcard p-5 text-center">
                    <p class="text-sm text-slate-300 mb-3">All seats are currently taken.</p>
                    <a href="{{ route('player.join') }}" class="text-xs font-bold uppercase tracking-wider text-signal hover:text-white">
                        &larr; Try another code
                    </a>
                </div>
            @endif
            @endif

            <div class="pt-3 border-t border-white/10 text-center">
                <a href="{{ route('player.join') }}" class="text-xs text-slate-400 hover:text-white transition">
                    &larr; Enter a different code
                </a>
            </div>
        </div>
    </div>
</x-layouts.app>
