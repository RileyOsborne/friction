<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] #[Title('Login')] class extends Component {
    public string $username = '';
    public string $password = '';
    public bool $remember = true;

    public function login(): void
    {
        $this->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        if (!Auth::attempt(['username' => $this->username, 'password' => $this->password], $this->remember)) {
            throw ValidationException::withMessages([
                'username' => __('auth.failed'),
            ]);
        }

        session()->regenerate();

        $this->redirectIntended(default: route('games.index', absolute: false));
    }
}; ?>

<div class="min-h-[calc(100vh-3.5rem)] flex items-center justify-center px-4 py-8 sm:py-10"
     x-data="{ showHostForm: {{ $errors->any() ? 'true' : 'false' }} }">
    <div class="w-full max-w-[48rem] grid grid-cols-1 md:grid-cols-2 gap-4 sm:gap-5 items-stretch">
        <!-- Player Access (Top on mobile single-column, Right on desktop 2-column) -->
        <div class="order-1 md:order-2 fx-card p-6 sm:p-7 flex flex-col justify-between">
            <div>
                <div class="mb-5 sm:mb-6">
                    <p class="fx-kicker text-signal mb-1">Player Access</p>
                    <h2 class="fx-display text-3xl text-white leading-none">Joining a Game?</h2>
                </div>

                <p class="text-sm text-slate-300 leading-relaxed mb-5">
                    Players don't need an account. Scan the QR code on the host display or enter the room code to jump straight in.
                </p>

                <div class="fx-subcard p-4 space-y-2.5 text-xs text-slate-300">
                    <div class="flex items-start gap-2.5">
                        <span class="fx-tabular font-bold text-signal shrink-0">01</span>
                        <span>Get the 6-character join code from the presentation screen.</span>
                    </div>
                    <div class="flex items-start gap-2.5">
                        <span class="fx-tabular font-bold text-signal shrink-0">02</span>
                        <span>Pick your seat or enter your name—no login required.</span>
                    </div>
                </div>
            </div>

            <div class="mt-6 space-y-4">
                <a href="{{ route('player.join') }}" class="fx-btn w-full !py-3 md:!py-2.5 bg-signal text-[#04131d] hover:bg-[#5ecaf9] border border-white/15 md:bg-surface-elev md:text-white md:border-signal/40 md:hover:bg-surface-hover md:hover:border-signal">
                    Join a Game &rarr;
                </a>

                <div class="pt-4 border-t border-white/10 flex items-center justify-between text-xs text-slate-400">
                    <span>First time playing?</span>
                    <a href="{{ route('rules') }}" class="text-slate-300 hover:text-white font-semibold transition">How to play &rarr;</a>
                </div>
            </div>
        </div>

        <!-- Host Sign In (Compact expandable bar on mobile single-column, full card on desktop 2-column) -->
        <div class="order-2 md:order-1 fx-card p-4 md:p-7 flex flex-col justify-between">
            <!-- Mobile compact collapsed trigger -->
            <button type="button"
                    @click="showHostForm = !showHostForm"
                    class="md:hidden w-full flex items-center justify-between gap-3 text-left cursor-pointer py-1">
                <div>
                    <p class="fx-kicker">Host Account</p>
                    <p class="text-sm font-bold text-white mt-0.5">Have a host account?</p>
                </div>
                <span class="fx-btn fx-btn-ghost !py-1.5 !px-3 !text-xs shrink-0"
                      x-text="showHostForm ? 'Hide' : 'Sign In'">Sign In</span>
            </button>

            <!-- Full Host Form (always visible on md+, toggles on mobile) -->
            <div class="md:flex md:flex-col md:justify-between md:h-full" :class="showHostForm ? 'block mt-4 pt-4 border-t border-white/10 md:mt-0 md:pt-0 md:border-0' : 'hidden md:flex'">
                <div>
                    <div class="hidden md:block mb-6">
                        <p class="fx-kicker mb-1">Host Console</p>
                        <h1 class="fx-display text-3xl text-white leading-none">Host Sign In</h1>
                    </div>

                    <form wire:submit="login" class="space-y-4">
                        <div>
                            <label for="username" class="block fx-kicker mb-1.5">Username</label>
                            <input wire:model="username" type="text" id="username" required class="fx-input" placeholder="Enter username">
                            @error('username') <p class="mt-1.5 text-xs text-friction font-medium">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <label for="password" class="block fx-kicker mb-1.5">Password</label>
                            <input wire:model="password" type="password" id="password" required class="fx-input" placeholder="Enter password">
                            @error('password') <p class="mt-1.5 text-xs text-friction font-medium">{{ $message }}</p> @enderror
                        </div>

                        <label for="remember" class="flex items-center gap-2 text-xs text-slate-400 cursor-pointer select-none pt-1">
                            <input wire:model="remember" type="checkbox" id="remember" class="rounded bg-canvas border-white/20 text-signal focus:ring-0">
                            <span>Keep me signed in</span>
                        </label>

                        <button type="submit" class="fx-btn fx-btn-primary w-full !py-2.5 mt-2">
                            Log In &rarr;
                        </button>
                    </form>
                </div>

                <div class="mt-6 pt-5 border-t border-white/10 flex items-center justify-between text-xs text-slate-400">
                    <span>Want to host games?</span>
                    <a href="{{ route('register') }}" class="text-signal hover:text-white font-semibold transition">Sign up &rarr;</a>
                </div>
            </div>
        </div>
    </div>
</div>
