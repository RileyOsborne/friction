<x-layouts.app title="Select Player - {{ $game->name }}">
    <div class="min-h-[calc(100vh-3.5rem)] flex items-center justify-center px-4 py-8">
        <div class="w-full max-w-sm fx-card p-6 space-y-5">
            <div class="text-center pb-4 border-b border-white/10">
                <span class="fx-badge bg-surface-elev text-signal border border-white/10 mb-2">CODE {{ $game->join_code }}</span>
                <h1 class="fx-display text-2xl text-white leading-tight">{{ $game->name }}</h1>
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

                <form method="POST" action="{{ route('player.register', $game->join_code) }}" class="space-y-3.5">
                    @csrf
                    <div>
                        <label class="block fx-kicker mb-1.5">Your Name</label>
                        <div class="flex gap-2">
                            <input type="text"
                                   name="name"
                                   placeholder="Enter your name"
                                   maxlength="255"
                                   autofocus
                                   class="fx-input flex-1 text-base font-semibold">
                            <input type="color"
                                   name="color"
                                   value="#38BDF8"
                                   title="Pick color"
                                   class="w-11 h-11 shrink-0 cursor-pointer rounded-md border border-white/20 bg-canvas p-1 [&::-webkit-color-swatch-wrapper]:p-0 [&::-webkit-color-swatch]:rounded-sm [&::-webkit-color-swatch]:border-0 [&::-moz-color-swatch]:rounded-sm [&::-moz-color-swatch]:border-0">
                        </div>
                        @error('name')
                            <p class="text-friction text-xs mt-1.5">{{ $message }}</p>
                        @enderror
                    </div>

                    <button type="submit" class="fx-btn fx-btn-primary w-full !py-3 !text-sm">
                        Join Game &rarr;
                    </button>
                </form>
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
