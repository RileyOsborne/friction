<x-layouts.app title="Join {{ $game->name }}">
    <div class="min-h-[calc(100vh-3.5rem)] flex items-center justify-center px-4 pt-6 pb-16 sm:py-8">
        <div class="w-full max-w-sm fx-card p-6 space-y-5">
            <div class="text-center pb-4 border-b border-white/10">
                <span class="fx-badge bg-surface-elev text-signal border border-white/10 mb-2">CODE {{ $game->join_code }}</span>
                <h1 class="fx-display text-2xl text-white leading-tight">{{ $game->name }}</h1>
                <p class="text-xs text-slate-400 mt-1">Enter your name to join</p>
            </div>

            <form method="POST" action="{{ route('player.register', $game->join_code) }}" class="space-y-4">
                @csrf
                <div>
                    <label class="block fx-kicker mb-1.5">Your Name</label>
                    <input type="text"
                           name="name"
                           placeholder="Your name"
                           maxlength="255"
                           autofocus
                           class="fx-input text-center text-lg font-semibold !py-3">
                    @error('name')
                        <p class="text-friction text-xs text-center mt-1.5">{{ $message }}</p>
                    @enderror
                </div>

                <button type="submit" class="fx-btn fx-btn-primary w-full !py-3 !text-sm">
                    Join Game &rarr;
                </button>
            </form>

            <div class="pt-3 border-t border-white/10 text-center">
                <a href="{{ route('player.join') }}" class="text-xs text-slate-400 hover:text-white transition">
                    &larr; Enter a different code
                </a>
            </div>
        </div>
    </div>
</x-layouts.app>
