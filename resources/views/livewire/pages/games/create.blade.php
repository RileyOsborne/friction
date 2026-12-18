<?php

use App\Models\Game;
use Livewire\Volt\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

new #[Layout('components.layouts.app')] #[Title('Create Game')] class extends Component {
    public string $name = '';

    public function save(): void
    {
        $this->validate([
            'name' => 'required|string|max:255',
        ]);

        $game = Game::create([
            'user_id' => auth()->id(),
            'name' => $this->name,
        ]);

        session()->flash('message', 'Game created! Add players or share the join code.');
        $this->redirect(route('games.show', $game), navigate: true);
    }
}; ?>

<div class="max-w-xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
    <div class="mb-6 pb-4 border-b border-white/10">
        <a href="{{ route('games.index') }}" class="fx-kicker hover:text-white transition inline-flex items-center gap-1.5 mb-2">
            &larr; Back to Games
        </a>
        <h1 class="fx-display text-3xl text-white leading-none">Create New Game</h1>
    </div>

    <form wire:submit="save" class="fx-card p-6 space-y-5">
        <div>
            <label class="block fx-kicker mb-1.5">Game Name</label>
            <input type="text"
                   wire:model="name"
                   placeholder="Friday Game Night"
                   autofocus
                   class="fx-input">
            @error('name') <p class="text-friction text-xs mt-1.5">{{ $message }}</p> @enderror
            <p class="text-slate-400 mt-2 text-xs leading-relaxed">
                Creating a game generates a join code for player devices. You can add players manually or let them join live.
            </p>
        </div>

        <div class="flex justify-end gap-2.5 pt-2 border-t border-white/10">
            <a href="{{ route('games.index') }}" class="fx-btn fx-btn-ghost">Cancel</a>
            <button type="submit" class="fx-btn fx-btn-primary">Create Game &rarr;</button>
        </div>
    </form>
</div>
