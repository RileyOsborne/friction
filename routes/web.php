<?php

use App\Http\Controllers\PlayerJoinController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;
use Livewire\Volt\Volt;

// Home - redirect to games or login
Route::get('/', function () {
    if (Auth::check()) {
        return redirect()->route('games.index');
    }
    return redirect()->route('login');
});

// Auth Routes
Route::middleware('guest')->group(function () {
    Volt::route('/login', 'pages.auth.login')->name('login');
    Volt::route('/register', 'pages.auth.register')->name('register');
});

Route::post('/logout', function () {
    Auth::logout();
    session()->invalidate();
    session()->regenerateToken();
    return redirect('/');
})->name('logout');

// Rules page
Volt::route('/rules', 'pages.rules')->name('rules');

// Authenticated Routes
Route::middleware('auth')->group(function () {
    // Category management
    Volt::route('/categories', 'pages.categories.index')->name('categories.index');
    Volt::route('/categories/create', 'pages.categories.create')->name('categories.create');
    Volt::route('/categories/{category}', 'pages.categories.show')->name('categories.show');
    Volt::route('/categories/{category}/edit', 'pages.categories.edit')->name('categories.edit');

    // Game management (all keyed by 6-char join_code)
    Volt::route('/games', 'pages.games.index')->name('games.index');
    Volt::route('/games/create', 'pages.games.create')->name('games.create');
    Volt::route('/games/{game}', 'pages.games.show')->name('games.show')
        ->missing(fn() => response()->view('errors.404', ['title' => 'Game Not Found', 'message' => 'This game no longer exists or may have been deleted.'], 404));
    Volt::route('/games/{game}/edit', 'pages.games.edit')->name('games.edit')
        ->missing(fn() => response()->view('errors.404', ['title' => 'Game Not Found', 'message' => 'This game no longer exists or may have been deleted.'], 404));

    // GM Gameplay Control Console
    Volt::route('/control/{game}', 'pages.games.control')->name('games.control')
        ->missing(fn() => response()->view('errors.404', ['title' => 'Game Not Found', 'message' => 'This game no longer exists or may have been deleted.'], 404));
});

// Presentation view (regular Blade, not Livewire - it's all JavaScript)
// Public so people in the room or a TV browser can open it by game code
Route::get('/present', function () {
    return view('games.present-join');
})->name('games.present.index');

Route::post('/present', function (\Illuminate\Http\Request $request) {
    $validated = $request->validate([
        'join_code' => 'required|string|size:6',
    ]);

    $code = strtoupper(trim($validated['join_code']));
    $game = \App\Models\Game::where('join_code', $code)->first();

    if (!$game) {
        return back()
            ->withInput()
            ->withErrors(['join_code' => 'Game not found. Check the 6-character code and try again.']);
    }

    return redirect()->route('games.present', $game);
})->name('games.present.find');

// Explicit not-found route for deleted games (used when redirecting after deletion)
Route::get('/present/{code}/not-found', function () {
    return response()->view('games.present-not-found');
})->name('games.present.not-found');

Route::get('/present/{game}', function (\App\Models\Game $game) {
    $game->load(['players', 'rounds.category.answers', 'rounds.playerAnswers.player']);
    return view('games.present', compact('game'));
})->name('games.present')
  ->missing(fn() => response()->view('games.present-not-found', [], 404));

// Player device routes (Public - players join via code)
Route::get('/join', [PlayerJoinController::class, 'index'])->name('player.join');
Route::post('/join', [PlayerJoinController::class, 'findGame'])->name('player.join.find');

// Game-specific join routes with branded missing-game handling
Route::get('/join/{game}', [PlayerJoinController::class, 'selectPlayer'])
    ->name('player.select')
    ->missing(fn() => response()->view('player.game-not-found', [], 404));
Route::post('/join/{game}/claim', [PlayerJoinController::class, 'claimPlayer'])
    ->name('player.claim')
    ->missing(fn() => response()->view('player.game-not-found', [], 404));
Route::post('/join/{game}/reconnect', [PlayerJoinController::class, 'reconnectPlayer'])
    ->name('player.reconnect')
    ->missing(fn() => response()->view('player.game-not-found', [], 404));
Route::post('/join/{game}/register', [PlayerJoinController::class, 'registerPlayer'])
    ->name('player.register')
    ->missing(fn() => response()->view('player.game-not-found', [], 404));

// Player game view (Livewire)
Volt::route('/play/{game}', 'pages.player.play')->name('player.play')
    ->missing(fn() => response()->view('player.game-not-found', [], 404));

// Player heartbeat (called by polling to keep session alive)
Route::post('/api/player/heartbeat', [PlayerJoinController::class, 'heartbeat'])->name('player.heartbeat');

// Player disconnect (beacon API for immediate disconnect on page close)
Route::post('/api/player/disconnect', [PlayerJoinController::class, 'disconnect'])->name('player.disconnect');

// Branded 404 fallback inside the web middleware group so auth/session state is available
Route::fallback(function () {
    return response()->view('errors.404', [], 404);
});
