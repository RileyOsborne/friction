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

        Auth::login($user, true);

        session()->regenerate();

        $this->redirect(route('games.index', absolute: false));
    }
}; ?>

<div class="min-h-[calc(100vh-3.5rem)] flex items-center justify-center px-4 py-10">
    <div class="w-full max-w-[48rem] grid grid-cols-1 md:grid-cols-2 gap-5 items-stretch">
        <!-- Create Host Account -->
        <div class="fx-card p-6 sm:p-7 flex flex-col justify-between">
            <div>
                <div class="mb-6">
                    <p class="fx-kicker mb-1">Host Console</p>
                    <h1 class="fx-display text-3xl text-white leading-none">Create Host Account</h1>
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
            </div>

            <div class="mt-6 pt-5 border-t border-white/10 flex items-center justify-between text-xs text-slate-400">
                <span>Already registered?</span>
                <a href="{{ route('login') }}" class="text-signal hover:text-white font-semibold transition">Sign in &rarr;</a>
            </div>
        </div>

        <!-- Player Redirect -->
        <div class="fx-card p-6 sm:p-7 flex flex-col justify-between">
            <div>
                <div class="mb-6">
                    <p class="fx-kicker text-signal mb-1">Player Access</p>
                    <h2 class="fx-display text-3xl text-white leading-none">Just Playing?</h2>
                </div>

                <p class="text-sm text-slate-300 leading-relaxed mb-5">
                    Accounts are only for Game Masters who create categories and run rounds. Players join directly with a room code.
                </p>

                <div class="fx-subcard p-4 space-y-2.5 text-xs text-slate-300">
                    <div class="flex items-start gap-2.5">
                        <span class="fx-tabular font-bold text-signal shrink-0">01</span>
                        <span>Get the 6-character join code from the presentation screen.</span>
                    </div>
                    <div class="flex items-start gap-2.5">
                        <span class="fx-tabular font-bold text-signal shrink-0">02</span>
                        <span>Pick your seat or enter your name—no account required.</span>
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
