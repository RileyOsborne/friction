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

<div class="min-h-[calc(100vh-3.5rem)] flex items-center justify-center px-4 sm:px-6 py-8">
    <div class="w-full max-w-xl">
        <div class="mb-6 pb-4 border-b border-white/10">
            <a href="{{ route('games.show', $game) }}" class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-surface-elev border border-white/12 hover:border-white/30 text-[11px] fx-tabular font-bold uppercase tracking-wider text-slate-300 hover:text-white transition mb-3">
                <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M15 19l-7-7 7-7"/>
                </svg>
                <span>Game Setup</span>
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
</div>
