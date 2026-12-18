@props([
    'title' => 'Friction',
    'hideNav' => false,
])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ $title }} - Friction</title>

    <!-- Favicons -->
    <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
    <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png">
    <link rel="manifest" href="/site.webmanifest">

    <!-- Styles & Scripts (self-hosted fonts bundled via Vite) -->
    <x-reverb-config />
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <!-- SortableJS for drag-and-drop -->
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js"></script>
</head>
<body class="min-h-screen fx-grid-bg text-slate-100 antialiased selection:bg-signal/30">
    @unless($hideNav || request()->routeIs('games.control'))
        <nav x-data="{ mobileOpen: false }" class="sticky top-0 z-50 bg-canvas/95 border-b border-white/10">
            <div class="max-w-[1400px] mx-auto px-4 sm:px-6 lg:px-8">
                <div class="flex items-center justify-between h-14">
                    <div class="flex items-center gap-8">
                        <a href="/" class="flex items-center">
                            <x-brand-logo size="text-2xl" />
                        </a>

                        <div class="hidden sm:flex items-center gap-6 text-xs font-bold uppercase tracking-wider">
                            @auth
                                <a href="{{ route('games.index') }}"
                                   class="relative py-4 transition {{ request()->routeIs('games.*') ? 'text-white' : 'text-slate-400 hover:text-white' }}">
                                    Games
                                    @if(request()->routeIs('games.*'))
                                        <span class="absolute bottom-0 left-0 right-0 h-0.5 bg-friction"></span>
                                    @endif
                                </a>
                                <a href="{{ route('categories.index') }}"
                                   class="relative py-4 transition {{ request()->routeIs('categories.*') ? 'text-white' : 'text-slate-400 hover:text-white' }}">
                                    Categories
                                    @if(request()->routeIs('categories.*'))
                                        <span class="absolute bottom-0 left-0 right-0 h-0.5 bg-friction"></span>
                                    @endif
                                </a>
                            @endauth
                            <a href="{{ route('rules') }}"
                               class="relative py-4 transition {{ request()->routeIs('rules') ? 'text-white' : 'text-slate-400 hover:text-white' }}">
                                Rules
                                @if(request()->routeIs('rules'))
                                    <span class="absolute bottom-0 left-0 right-0 h-0.5 bg-friction"></span>
                                @endif
                            </a>
                            <a href="{{ route('player.join') }}"
                               class="relative py-4 transition {{ request()->routeIs('player.*') ? 'text-white' : 'text-slate-400 hover:text-white' }}">
                                Join
                                @if(request()->routeIs('player.*'))
                                    <span class="absolute bottom-0 left-0 right-0 h-0.5 bg-friction"></span>
                                @endif
                            </a>
                        </div>
                    </div>

                    <div class="hidden sm:flex items-center gap-4">
                        @auth
                            <span class="text-xs font-mono uppercase tracking-wider text-slate-400">{{ auth()->user()->name }}</span>
                            <span class="w-px h-4 bg-white/10"></span>
                            <form method="POST" action="{{ route('logout') }}" id="logout-form">
                                @csrf
                                <button type="submit" class="text-xs font-bold uppercase tracking-wider text-slate-400 hover:text-friction transition cursor-pointer">
                                    Logout
                                </button>
                            </form>
                        @else
                            <a href="{{ route('login') }}" class="text-xs font-bold uppercase tracking-wider {{ request()->routeIs('login') ? 'text-white' : 'text-slate-400 hover:text-white' }} transition">
                                Login
                            </a>
                            <a href="{{ route('register') }}" class="fx-btn fx-btn-primary !py-1.5 !px-3.5">
                                Register
                            </a>
                        @endauth
                    </div>

                    <!-- Mobile menu button -->
                    <button type="button"
                            @click="mobileOpen = !mobileOpen"
                            class="sm:hidden inline-flex items-center justify-center p-2 rounded-md text-slate-400 hover:text-white hover:bg-surface-elev transition"
                            aria-label="Toggle navigation">
                        <svg x-show="!mobileOpen" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                        </svg>
                        <svg x-show="mobileOpen" x-cloak class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </button>
                </div>
            </div>

            <!-- Mobile Drawer -->
            <div x-show="mobileOpen" x-cloak class="sm:hidden border-t border-white/10 bg-surface px-4 py-3 space-y-2">
                @auth
                    <a href="{{ route('games.index') }}" class="block px-3 py-2 rounded-md text-xs font-bold uppercase tracking-wider {{ request()->routeIs('games.*') ? 'bg-surface-elev text-white' : 'text-slate-400' }}">Games</a>
                    <a href="{{ route('categories.index') }}" class="block px-3 py-2 rounded-md text-xs font-bold uppercase tracking-wider {{ request()->routeIs('categories.*') ? 'bg-surface-elev text-white' : 'text-slate-400' }}">Categories</a>
                @endauth
                <a href="{{ route('rules') }}" class="block px-3 py-2 rounded-md text-xs font-bold uppercase tracking-wider {{ request()->routeIs('rules') ? 'bg-surface-elev text-white' : 'text-slate-400' }}">Rules</a>
                <a href="{{ route('player.join') }}" class="block px-3 py-2 rounded-md text-xs font-bold uppercase tracking-wider {{ request()->routeIs('player.*') ? 'bg-surface-elev text-white' : 'text-slate-400' }}">Join Game</a>

                <div class="pt-2 mt-2 border-t border-white/10 flex items-center justify-between px-3">
                    @auth
                        <span class="text-xs font-mono text-slate-400">{{ auth()->user()->name }}</span>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="text-xs font-bold uppercase tracking-wider text-friction">Logout</button>
                        </form>
                    @else
                        <a href="{{ route('login') }}" class="text-xs font-bold uppercase tracking-wider text-slate-300">Login</a>
                        <a href="{{ route('register') }}" class="fx-btn fx-btn-primary !py-1.5 !px-3">Register</a>
                    @endauth
                </div>
            </div>
        </nav>
    @endunless

    <main>
        {{ $slot }}
    </main>
</body>
</html>
