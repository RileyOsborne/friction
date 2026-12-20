<?php

use App\Models\Game;
use App\Events\GameDeleted;
use Livewire\Volt\Component;
use Livewire\WithPagination;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

new #[Layout('components.layouts.app')] #[Title('Games')] class extends Component {
    use WithPagination;

    public bool $showDeleteModal = false;
    public ?string $gameToDelete = null;
    public ?string $gameToDeleteName = null;
    public int $perPage = 10;

    public function updatedPerPage(): void
    {
        $this->resetPage();
    }

    public function with(): array
    {
        return [
            'games' => auth()->user()->games()
                ->withCount('players', 'rounds')
                ->latest()
                ->paginate($this->perPage),
            'categoryCount' => auth()->user()->categories()->count(),
        ];
    }

    public function confirmDelete(string $gameId, string $gameName): void
    {
        $this->gameToDelete = $gameId;
        $this->gameToDeleteName = $gameName;
        $this->showDeleteModal = true;
    }

    public function cancelDelete(): void
    {
        $this->showDeleteModal = false;
        $this->gameToDelete = null;
        $this->gameToDeleteName = null;
    }

    public function deleteGame(): void
    {
        if (!$this->gameToDelete) return;

        $game = auth()->user()->games()->find($this->gameToDelete);
        if (!$game) {
            $this->cancelDelete();
            return;
        }

        // Broadcast deletion event before deleting so connected clients can react
        safe_broadcast(new GameDeleted($game->id));

        $game->delete();
        $this->cancelDelete();
        session()->flash('message', 'Game deleted successfully.');
    }

    public function startGame(Game $game): void
    {
        if ($game->status !== 'ready') {
            return;
        }

        $game->update([
            'status' => 'playing',
            'current_round' => 1,
        ]);

        // Set first round to intro
        $game->rounds()->where('round_number', 1)->update(['status' => 'intro']);

        $this->redirect(route('games.control', $game), navigate: true);
    }

    public function viewGame(Game $game): void
    {
        if ($game->status === 'playing') {
            $this->redirect(route('games.control', $game), navigate: true);
        } else {
            $this->redirect(route('games.show', $game), navigate: true);
        }
    }

    public function createGame(): void
    {
        $game = Game::create([
            'user_id' => auth()->id(),
            'name' => 'New Game ' . now()->format('M j, Y'),
            'status' => 'draft',
        ]);

        $this->redirect(route('games.show', $game), navigate: true);
    }
}; ?>

<div class="max-w-[105rem] mx-auto px-4 sm:px-6 lg:px-8 xl:px-10 py-6 sm:py-8 min-h-[calc(100vh-3.5rem)] flex flex-col">
    <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4 pb-5 mb-6 border-b border-white/10">
        <div>
            <p class="fx-kicker mb-1">Match Control</p>
            <h1 class="fx-display text-3xl text-white leading-none">Games</h1>
        </div>
        <button wire:click="createGame" class="fx-btn fx-btn-primary self-start sm:self-auto">
            + New Game
        </button>
    </div>

    @if (session('message'))
        <div wire:key="flash-game-msg-{{ md5(session('message')) }}-{{ now()->timestamp }}"
             x-data="{ show: true }"
             x-init="setTimeout(() => show = false, 4000)"
             x-show="show"
             x-transition.opacity.duration.200ms
             class="fixed top-16 right-5 z-40 max-w-md flex items-center gap-3 px-4 py-3 rounded-lg bg-surface-elev border border-safe/50 text-safe text-sm font-medium shadow-2xl">
            <span class="flex-1">{{ session('message') }}</span>
            <button type="button" @click="show = false" class="text-slate-400 hover:text-white leading-none text-base cursor-pointer">&times;</button>
        </div>
    @endif

    @if($games->isEmpty())
        <div class="flex-1 flex items-center justify-center py-8">
            <div class="w-full max-w-4xl space-y-5">
                <div class="fx-card p-7 sm:p-8 flex flex-col sm:flex-row sm:items-center justify-between gap-6">
                    <div class="space-y-2 max-w-lg">
                        <span class="fx-badge bg-signal/10 text-signal border border-signal/35">Host Console</span>
                        <h2 class="fx-display text-3xl sm:text-4xl text-white leading-none pt-1">Ready to Run a Match?</h2>
                        <p class="text-sm text-slate-300 leading-relaxed">
                            Create a game to generate a live 6-character join code, pick your Top-10 categories, and launch the presentation board on any TV.
                        </p>
                    </div>
                    <button wire:click="createGame" class="fx-btn fx-btn-primary !px-6 !py-3.5 !text-sm shrink-0">
                        + Create First Game &rarr;
                    </button>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <a href="{{ route('categories.index') }}" class="fx-card p-5 hover:border-white/25 transition flex flex-col justify-between gap-4 group">
                        <div class="space-y-1.5">
                            <div class="flex items-center justify-between">
                                <span class="fx-kicker text-signal">01 · Library</span>
                                <span class="fx-tabular text-xs font-bold {{ $categoryCount > 0 ? 'text-safe' : 'text-gold' }}">{{ $categoryCount }} ready</span>
                            </div>
                            <h3 class="fx-display text-xl text-white">Category Deck</h3>
                            <p class="text-xs text-slate-400 leading-relaxed">
                                {{ $categoryCount > 0 ? 'Browse, edit, or add custom Top-10 + Friction lists.' : 'Import the 75-category Starter Pack or build your own lists.' }}
                            </p>
                        </div>
                        <span class="text-xs font-bold uppercase tracking-wider text-signal group-hover:text-white transition">Open Categories &rarr;</span>
                    </a>

                    <div class="fx-card p-5 flex flex-col justify-between gap-4">
                        <div class="space-y-1.5">
                            <span class="fx-kicker text-slate-400">02 · Lobby</span>
                            <h3 class="fx-display text-xl text-white">Players Join Live</h3>
                            <p class="text-xs text-slate-400 leading-relaxed">
                                Players scan the QR code or enter the room code on their device—no account needed.
                            </p>
                        </div>
                        <span class="fx-tabular text-[11px] text-slate-500">Supports 1–12+ players</span>
                    </div>

                    <a href="{{ route('rules') }}" class="fx-card p-5 hover:border-white/25 transition flex flex-col justify-between gap-4 group">
                        <div class="space-y-1.5">
                            <span class="fx-kicker text-slate-400">03 · Broadcast</span>
                            <h3 class="fx-display text-xl text-white">Present &amp; Play</h3>
                            <p class="text-xs text-slate-400 leading-relaxed">
                                Put the Presentation tab on a TV or monitor while you run rounds from your host device.
                            </p>
                        </div>
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-300 group-hover:text-white transition">Review Rules &rarr;</span>
                    </a>
                </div>
            </div>
        </div>
    @else
        <div class="fx-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead class="bg-surface-elev border-b border-white/10">
                        <tr>
                            <th class="px-5 py-3 fx-kicker">Game</th>
                            <th class="px-5 py-3 fx-kicker">Status</th>
                            <th class="px-5 py-3 fx-kicker text-center">Players</th>
                            <th class="px-5 py-3 fx-kicker text-center">Rounds</th>
                            <th class="px-5 py-3 fx-kicker text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/[0.06]">
                        @foreach($games as $game)
                            <tr wire:key="game-row-{{ $game->id }}"
                                wire:click="viewGame('{{ $game->join_code }}')"
                                class="hover:bg-surface-elev/70 group cursor-pointer">
                                <td class="px-5 py-3.5">
                                    <div class="font-semibold text-white text-sm sm:text-base group-hover:text-signal transition">{{ $game->name }}</div>
                                    <div class="fx-tabular text-xs text-slate-500 mt-0.5">{{ $game->join_code }}</div>
                                </td>
                                <td class="px-5 py-3.5">
                                    <span class="fx-badge border
                                        @switch($game->status)
                                            @case('draft') bg-surface-elev text-slate-400 border-white/10 @break
                                            @case('ready') bg-signal/10 text-signal border-signal/35 @break
                                            @case('playing') bg-safe/10 text-safe border-safe/35 @break
                                            @case('completed') bg-slate-800 text-slate-300 border-white/15 @break
                                        @endswitch
                                    ">
                                        @if($game->status === 'playing')
                                            <span class="w-1.5 h-1.5 rounded-full bg-safe"></span>
                                        @endif
                                        {{ $game->status }}
                                    </span>
                                </td>
                                <td class="px-5 py-3.5 text-center">
                                    <span class="fx-tabular text-sm font-bold text-white">{{ $game->players_count }}</span>
                                    <span class="fx-tabular text-xs text-slate-500">/ {{ $game->player_count }}</span>
                                </td>
                                <td class="px-5 py-3.5 text-center">
                                    <span class="fx-tabular text-sm font-bold text-white">
                                        @if($game->status === 'playing')
                                            {{ $game->current_round }} / {{ $game->total_rounds }}
                                        @else
                                            {{ $game->rounds_count }} / {{ $game->total_rounds }}
                                        @endif
                                    </span>
                                </td>
                                <td class="px-5 py-3.5 text-right" wire:click.stop>
                                    <div class="flex justify-end items-center gap-2.5">
                                        @if($game->status === 'playing')
                                            <a href="{{ route('games.control', $game) }}" class="fx-btn fx-btn-safe !py-1.5 !px-3">
                                                Resume
                                            </a>
                                        @elseif($game->status === 'ready')
                                            <button wire:click="startGame('{{ $game->join_code }}')" class="fx-btn fx-btn-safe !py-1.5 !px-3">
                                                Start
                                            </button>
                                            <a href="{{ route('games.show', $game) }}" class="fx-btn fx-btn-ghost !py-1.5 !px-3">
                                                Setup
                                            </a>
                                        @elseif($game->status === 'completed')
                                            <a href="{{ route('games.show', $game) }}" class="fx-btn fx-btn-ghost !py-1.5 !px-3">
                                                Results
                                            </a>
                                        @else
                                            <a href="{{ route('games.show', $game) }}" class="fx-btn fx-btn-ghost !py-1.5 !px-3">
                                                Setup
                                            </a>
                                        @endif

                                        <button wire:click="confirmDelete('{{ $game->id }}', '{{ addslashes($game->name) }}')"
                                                title="Delete Game"
                                                class="p-1.5 rounded-md text-slate-500 hover:text-friction hover:bg-friction/10 transition cursor-pointer">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                            </svg>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="mt-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
            <div class="flex items-center gap-4 text-slate-400">
                <span class="fx-tabular">
                    {{ $games->firstItem() ?? 0 }}–{{ $games->lastItem() ?? 0 }} of {{ $games->total() }}
                </span>
                <div class="flex items-center gap-1">
                    <span class="text-slate-500 mr-1">Per page:</span>
                    @foreach([10, 20, 50] as $size)
                        <button wire:click="$set('perPage', {{ $size }})"
                                class="px-2 py-1 rounded fx-tabular font-bold transition cursor-pointer {{ $perPage === $size ? 'bg-signal text-canvas' : 'text-slate-400 hover:text-white hover:bg-surface-elev' }}">
                            {{ $size }}
                        </button>
                    @endforeach
                </div>
            </div>
            <div>
                {{ $games->links('vendor.livewire.simple') }}
            </div>
        </div>
    @endif

    <!-- Delete Game Confirmation Modal -->
    @if($showDeleteModal)
        <div class="fixed inset-0 z-50 overflow-y-auto" aria-modal="true">
            <div class="flex min-h-screen items-center justify-center p-4">
                <div class="fixed inset-0 bg-black/75" wire:click="cancelDelete"></div>

                <div class="relative fx-card w-full max-w-md overflow-hidden">
                    <div class="px-5 py-4 border-b border-white/10 flex justify-between items-center bg-surface-elev">
                        <h3 class="fx-display text-lg text-friction">Delete Game</h3>
                        <button wire:click="cancelDelete" class="text-slate-400 hover:text-white text-xl leading-none cursor-pointer">&times;</button>
                    </div>

                    <div class="p-5">
                        <p class="text-sm text-slate-200 mb-1.5">
                            Delete <span class="font-semibold text-white">{{ $gameToDeleteName }}</span>?
                        </p>
                        <p class="text-xs text-slate-400 mb-5 leading-relaxed">
                            This disconnects any active players and permanently deletes this session.
                        </p>

                        <div class="flex justify-end gap-2.5">
                            <button wire:click="cancelDelete" class="fx-btn fx-btn-ghost">Cancel</button>
                            <button wire:click="deleteGame" class="fx-btn fx-btn-danger">Delete Game</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
