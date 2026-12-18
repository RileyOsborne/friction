<?php

namespace App\Providers;

use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Force a clean full reload during wire:navigate whenever a deploy updates Vite asset hashes
        Vite::useStyleTagAttributes(['data-navigate-track' => 'reload']);
        Vite::useScriptTagAttributes(['data-navigate-track' => 'reload']);
    }
}
