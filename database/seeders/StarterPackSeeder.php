<?php

namespace Database\Seeders;

use App\Support\CategoryPackManager;
use Illuminate\Database\Seeder;

class StarterPackSeeder extends Seeder
{
    /**
     * Seed a category pack (defaults to the core 'starter' pack).
     */
    public function run(?int $userId = null, string $packKey = 'starter'): void
    {
        CategoryPackManager::importForUser($packKey, $userId);
    }
}
