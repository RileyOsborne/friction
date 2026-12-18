<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] #[Title('Register')] class extends Component {
    public string $name = '';
    public string $username = '';
    public string $password = '';
    public string $password_confirmation = '';

    public function register(): void
    {
        $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'string', 'confirmed', Rules\Password::defaults()],
        ]);

        $user = User::create([
            'name' => $this->name,
            'username' => $this->username,
            'password' => Hash::make($this->password),
        ]);

        Auth::login($user);

        $this->redirect(route('games.index', absolute: false), navigate: true);
    }
}; ?>

<div class="min-h-[calc(100vh-3.5rem)] flex items-center justify-center px-4 py-10">
    <div class="w-full max-w-sm fx-card p-6 sm:p-7">
        <div class="mb-6">
            <p class="fx-kicker mb-1">Host Console</p>
            <h1 class="fx-display text-3xl text-white leading-none">Create Account</h1>
        </div>

        <form wire:submit="register" class="space-y-4">
            <div>
                <label for="name" class="block fx-kicker mb-1.5">Display Name</label>
                <input wire:model="name" type="text" id="name" required autofocus class="fx-input" placeholder="e.g. Riley">
                @error('name') <p class="mt-1.5 text-xs text-friction font-medium">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="username" class="block fx-kicker mb-1.5">Username</label>
                <input wire:model="username" type="text" id="username" required class="fx-input" placeholder="Choose a username">
                @error('username') <p class="mt-1.5 text-xs text-friction font-medium">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="password" class="block fx-kicker mb-1.5">Password</label>
                <input wire:model="password" type="password" id="password" required class="fx-input" placeholder="Create password">
                @error('password') <p class="mt-1.5 text-xs text-friction font-medium">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="password_confirmation" class="block fx-kicker mb-1.5">Confirm Password</label>
                <input wire:model="password_confirmation" type="password" id="password_confirmation" required class="fx-input" placeholder="Repeat password">
            </div>

            <button type="submit" class="fx-btn fx-btn-primary w-full !py-2.5 mt-2">
                Create Account &rarr;
            </button>
        </form>

        <div class="mt-6 pt-5 border-t border-white/10 flex items-center justify-between text-xs text-slate-400">
            <span>Already registered?</span>
            <a href="{{ route('login') }}" class="text-signal hover:text-white font-semibold transition">Sign in &rarr;</a>
        </div>
    </div>
</div>
