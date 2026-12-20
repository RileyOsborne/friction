<x-layouts.app :title="$title ?? 'Page Not Found'">
    <div class="min-h-[calc(100vh-3.5rem)] flex items-center justify-center px-4 pt-6 pb-16 sm:py-10">
        <div class="w-full max-w-md fx-card p-6 sm:p-8 text-center space-y-5">
            <div class="space-y-2">
                <x-brand-logo size="text-3xl" />
                <div>
                    <span class="fx-badge bg-friction/15 text-friction border border-friction/40">404 · Not Found</span>
                </div>
            </div>

            <div class="space-y-1.5">
                <h1 class="fx-display text-3xl sm:text-4xl text-white leading-none">{{ $title ?? 'Page Not Found' }}</h1>
                <p class="text-sm text-slate-400 leading-relaxed">
                    {{ $message ?? "The page you're looking for doesn't exist or may have moved." }}
                </p>
            </div>

            <div class="pt-2 space-y-2.5">
                @auth
                    <a href="{{ route('games.index') }}" class="fx-btn fx-btn-primary w-full !py-3 !text-sm">
                        &larr; Back to Games Dashboard
                    </a>
                @else
                    <a href="{{ route('player.join') }}" class="fx-btn fx-btn-primary w-full !py-3 !text-sm">
                        Join a Game &rarr;
                    </a>
                    <a href="{{ route('login') }}" class="fx-btn fx-btn-ghost w-full !py-2.5 !text-xs">
                        Host Sign In
                    </a>
                @endauth
            </div>
        </div>
    </div>
</x-layouts.app>
