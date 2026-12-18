<x-layouts.presentation title="Game Not Found">
    <div class="w-screen h-screen flex items-center justify-center p-[2rem]">
        <div class="fx-card p-[3.2rem] text-center max-w-[38rem] w-full animate-fade-in space-y-[1.4rem]">
            <div>
                <x-brand-logo size="text-[4rem]" />
            </div>

            <div class="w-[4.5rem] h-[4.5rem] mx-auto rounded-full bg-surface-elev border border-white/10 flex items-center justify-center">
                <svg class="w-[2.2rem] h-[2.2rem] text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M9.75 9.75l4.5 4.5m0-4.5l-4.5 4.5M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
            </div>

            <div class="space-y-[0.5rem]">
                <h1 class="fx-display text-[2.4rem] text-white leading-none">Game Not Found</h1>
                <p class="text-[1.1rem] text-slate-400">This game has been deleted or no longer exists.</p>
            </div>

            <p class="fx-kicker !text-[0.8rem] pt-[0.5rem]">You can safely close this tab</p>
        </div>
    </div>
</x-layouts.presentation>
