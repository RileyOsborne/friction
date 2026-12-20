<x-layouts.player title="Game No Longer Exists">
    <div class="min-h-screen flex items-center justify-center px-4 pt-6 pb-16 sm:py-10">
        <div class="w-full max-w-sm fx-card p-6 sm:p-7 text-center space-y-5">
            <div class="space-y-2">
                <x-brand-logo size="text-3xl" />
                <div>
                    <span class="fx-badge bg-friction/15 text-friction border border-friction/40">Game Ended</span>
                </div>
            </div>

            <div class="space-y-1.5">
                <h1 class="fx-display text-3xl text-white leading-none">Game No Longer Exists</h1>
                <p class="text-sm text-slate-400 leading-relaxed">
                    This game was deleted by the host or the link is no longer valid.
                </p>
            </div>

            <div class="pt-1 space-y-2.5">
                <a href="{{ route('player.join') }}" class="fx-btn fx-btn-primary w-full !py-3 !text-sm">
                    Join a New Game &rarr;
                </a>
                @auth
                    <a href="{{ route('games.index') }}" class="fx-btn fx-btn-ghost w-full !py-2.5 !text-xs">
                        &larr; Host Dashboard
                    </a>
                @endauth
            </div>
        </div>
    </div>
</x-layouts.player>
