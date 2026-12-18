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
    <div class="w-full max-w-sm fx-card p-6 sm:p-7">
        <div class="mb-6">
            <p class="fx-kicker mb-1">Host Console</p>
            <h1 class="fx-display text-3xl text-white leading-none">Sign In</h1>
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

        <div class="mt-6 pt-5 border-t border-white/10 flex items-center justify-between text-xs text-slate-400">
            <span>New host?</span>
            <a href="{{ route('register') }}" class="text-signal hover:text-white font-semibold transition">Create account &rarr;</a>
        </div>
    </div>
</div>
