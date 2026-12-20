<x-layouts.presentation title="Game Not Found">
    <div class="w-screen h-screen flex items-center justify-center p-[2rem]">
        <div class="fx-card p-[3.2rem] text-center max-w-[38rem] w-full animate-fade-in space-y-[1.4rem]">
            <div>
                <x-brand-logo size="text-[4rem]" />
            </div>

            <div>
                <span class="fx-badge !text-[0.85rem] bg-friction/15 text-friction border border-friction/40">404 · Not Found</span>
            </div>

            <div class="space-y-[0.5rem]">
                <h1 class="fx-display text-[2.8rem] text-white leading-none">Game No Longer Exists</h1>
                <p class="text-[1.15rem] text-slate-400">This game has been deleted or the code is invalid.</p>
            </div>

            <div class="flex flex-wrap items-center justify-center gap-[0.9rem] pt-[0.6rem]">
                <a href="{{ route('games.present.index') }}" class="fx-btn fx-btn-primary !text-[0.9rem] !px-[1.4rem] !py-[0.75rem]">
                    Enter Another Code &rarr;
                </a>
                <a href="{{ route('games.index') }}" class="fx-btn fx-btn-ghost !text-[0.9rem] !px-[1.4rem] !py-[0.75rem]">
                    Host Dashboard
                </a>
            </div>
        </div>
    </div>
</x-layouts.presentation>
