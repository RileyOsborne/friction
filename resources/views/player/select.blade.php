<x-layouts.app title="Select Player - {{ $game->name }}">
    <div class="min-h-[calc(100vh-3.5rem)] flex items-center justify-center px-4 pt-6 pb-16 sm:py-8">
        <div class="w-full max-w-sm fx-card p-6 space-y-5">
            <div class="text-center pb-4 border-b border-white/10">
                <span class="fx-badge bg-surface-elev text-signal border border-white/10 mb-2">CODE {{ $game->join_code }}</span>
                <h1 class="font-display font-extrabold tracking-tight text-2xl text-white leading-tight">{{ $game->name }}</h1>
                <p class="text-xs text-slate-400 mt-1">Claim your seat or register as a new player</p>
            </div>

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
            @elseif($availablePlayers->isEmpty() && $disconnectedPlayers->isEmpty())
                <div class="fx-subcard p-5 text-center">
                    <p class="text-sm text-slate-300 mb-3">All seats are currently taken.</p>
                    <a href="{{ route('player.join') }}" class="text-xs font-bold uppercase tracking-wider text-signal hover:text-white">
                        &larr; Try another code
                    </a>
                </div>
            @endif

            <div class="pt-3 border-t border-white/10 text-center">
                <a href="{{ route('player.join') }}" class="text-xs text-slate-400 hover:text-white transition">
                    &larr; Enter a different code
                </a>
            </div>
        </div>
    </div>
</x-layouts.app>
