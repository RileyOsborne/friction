<x-layouts.app title="Present Game">
    <div class="min-h-[calc(100vh-3.5rem)] flex items-center justify-center px-4 pt-6 pb-16 sm:py-10">
        <div class="w-full max-w-sm fx-card p-6 sm:p-7">
            <div class="text-center mb-6">
                <x-brand-logo size="text-4xl" />
                <p class="fx-kicker mt-2">TV / Display Presentation</p>
                <p class="text-xs text-slate-400 mt-1">Enter the 6-character game code to open the presentation view</p>
            </div>

            <form method="POST" action="{{ route('games.present.find') }}" class="space-y-4">
                @csrf
                @error('join_code')
                    <div class="bg-[#2a1219] border border-friction/55 rounded-lg px-3.5 py-2.5 flex items-start gap-2.5 text-left">
                        <svg class="w-4 h-4 text-friction shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
                        </svg>
                        <p class="text-sm font-semibold text-white leading-snug">{{ $message }}</p>
                    </div>
                @enderror

                <div>
                    <input type="text"
                           name="join_code"
                           value="{{ old('join_code') }}"
                           placeholder="XXXXXX"
                           maxlength="6"
                           autocomplete="off"
                           autofocus
                           class="fx-input text-center text-3xl fx-tabular font-extrabold tracking-[0.26em] uppercase !py-3.5 !px-3">
                </div>

                <button type="submit" class="fx-btn fx-btn-primary w-full !py-3 !text-sm">
                    Open Presentation &rarr;
                </button>
            </form>

            <div class="mt-6 pt-5 border-t border-white/10 text-center space-y-2">
                <a href="{{ route('player.join') }}" class="block text-xs text-slate-400 hover:text-white transition">
                    Joining as a player instead? Enter code &rarr;
                </a>
                <a href="{{ route('games.index') }}" class="block text-xs text-slate-500 hover:text-white transition">
                    Host dashboard &rarr;
                </a>
            </div>
        </div>
    </div>
</x-layouts.app>
