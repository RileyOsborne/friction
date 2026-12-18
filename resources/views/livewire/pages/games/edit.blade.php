<?php

use App\Models\Game;
use Livewire\Volt\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

new #[Layout('components.layouts.app')] #[Title('Edit Game')] class extends Component {
    public Game $game;
    public string $name = '';
    public int $playerCount = 2;

    public function mount(Game $game): void
    {
        abort_unless($game->user_id === auth()->id(), 403);
        $this->game = $game;
        $this->name = $game->name;
        $this->playerCount = $game->player_count;
    }

    public function save(): void
    {
        $this->validate([
            'name' => 'required|string|max:255',
        ]);

        $this->game->update([
            'name' => $this->name,
        ]);

        session()->flash('message', 'Game updated successfully.');
        $this->redirect(route('games.show', $this->game), navigate: true);
    }
}; ?>

<div class="max-w-xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
    <div class="mb-6 pb-4 border-b border-white/10">
        <a href="{{ route('games.show', $game) }}" class="fx-kicker hover:text-white transition inline-flex items-center gap-1.5 mb-2">
            &larr; Back to Game Setup
        </a>
        <h1 class="fx-display text-3xl text-white leading-none">Edit Game</h1>
    </div>

    <form wire:submit="save" class="fx-card p-6 space-y-5">
        <div>
            <label class="block fx-kicker mb-1.5">Game Name</label>
            <input type="text" wire:model="name" class="fx-input">
            @error('name') <p class="text-friction text-xs mt-1.5">{{ $message }}</p> @enderror
        </div>

        <div class="grid grid-cols-2 gap-3">
            <div class="fx-subcard p-3">
                <div class="fx-kicker mb-1">Players</div>
                <div class="fx-tabular text-lg font-bold text-white">{{ $game->player_count }}</div>
            </div>
            <div class="fx-subcard p-3">
                <div class="fx-kicker mb-1">Total Rounds</div>
                <div class="fx-tabular text-lg font-bold text-white">{{ $game->total_rounds }}</div>
            </div>
        </div>

        <div class="flex justify-end gap-2.5 pt-2 border-t border-white/10">
            <a href="{{ route('games.show', $game) }}" class="fx-btn fx-btn-ghost">Cancel</a>
            <button type="submit" class="fx-btn fx-btn-primary">Save Changes</button>
        </div>
    </form>
</div>
