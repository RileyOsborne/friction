<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] #[Title('Login')] class extends Component {
    public string $username = '';
    public string $password = '';
    public bool $remember = false;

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

        $this->redirectIntended(default: route('games.index', absolute: false), navigate: true);
    }
}; ?>

<div class="min-h-[calc(100vh-3.5rem)] flex items-center justify-center px-4 py-10">
    <div class="w-full max-w-[48rem] grid grid-cols-1 md:grid-cols-2 gap-5 items-stretch">
        <!-- Host Sign In -->
        <div class="fx-card p-6 sm:p-7 flex flex-col justify-between">
            <div>
                <div class="mb-6">
                    <p class="fx-kicker mb-1">Host Console</p>
                    <h1 class="fx-display text-3xl text-white leading-none">Host Sign In</h1>
                </div>

                <form wire:submit="login" class="space-y-4">
                    <div>
                        <label for="username" class="block fx-kicker mb-1.5">Username</label>
                        <input wire:model="username" type="text" id="username" required autofocus class="fx-input" placeholder="Enter username">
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

        <!-- Player Redirect -->
        <div class="fx-card p-6 sm:p-7 flex flex-col justify-between">
            <div>
                <div class="mb-6">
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

            <div class="mt-6 space-y-5">
                <a href="{{ route('player.join') }}" class="fx-btn fx-btn-ghost w-full py-2.5 border-signal/40 text-white hover:border-signal">
                    Join a Game &rarr;
                </a>

                <div class="pt-5 border-t border-white/10 flex items-center justify-between text-xs text-slate-400">
                    <span>First time playing?</span>
                    <a href="{{ route('rules') }}" class="text-slate-300 hover:text-white font-semibold transition">How to play &rarr;</a>
                </div>
            </div>
        </div>
    </div>
</div>
