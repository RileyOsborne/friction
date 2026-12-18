<x-layouts.app title="Join Game">
    <div class="min-h-[calc(100vh-3.5rem)] flex items-center justify-center px-4 pt-6 pb-16 sm:py-10">
        <div class="w-full max-w-sm fx-card p-6 sm:p-7">
            <div class="text-center mb-6">
                <x-brand-logo size="text-4xl" />
                <p class="fx-kicker mt-2">Enter 6-Character Join Code</p>
            </div>

            <form method="POST" action="{{ route('player.join.find') }}" class="space-y-4">
                @csrf
                <div>
                    <input type="text"
                           name="join_code"
                           placeholder="XXXXXX"
                           maxlength="6"
                           autocomplete="off"
                           autofocus
                           class="fx-input text-center text-3xl fx-tabular font-extrabold tracking-[0.26em] uppercase !py-3.5 !px-3">
                    @error('join_code')
                        <p class="text-friction text-xs text-center mt-2 font-medium">{{ $message }}</p>
                    @enderror
                </div>

                <button type="submit" class="fx-btn fx-btn-primary w-full !py-3 !text-sm">
                    Join Game &rarr;
                </button>
            </form>

            <div class="mt-6 pt-5 border-t border-white/10 text-center">
                <a href="{{ route('games.index') }}" class="text-xs text-slate-400 hover:text-white transition">
                    Hosting a game? Open dashboard &rarr;
                </a>
            </div>
        </div>
    </div>
</x-layouts.app>
