<?php

use App\Support\CategoryPackManager;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('categories') || !Schema::hasTable('answers') || !Schema::hasColumn('answers', 'aliases')) {
            return;
        }

        // Sync spoiler-free descriptions and per-answer aliases into already-imported built-in pack categories
        foreach (CategoryPackManager::registry() as $meta) {
            if (!is_file($meta['data_path'])) {
                continue;
            }
            $data = require $meta['data_path'];
            $categories = $data['categories'] ?? [];

            foreach ($categories as $catData) {
                $title = $catData['title'] ?? null;
                if (!$title) {
                    continue;
                }

                $matchingCategoryIds = DB::table('categories')
                    ->where('title', $title)
                    ->where('is_starter', true)
                    ->pluck('id');

                if ($matchingCategoryIds->isEmpty()) {
                    continue;
                }

                if (array_key_exists('description', $catData)) {
                    DB::table('categories')
                        ->whereIn('id', $matchingCategoryIds)
                        ->update(['description' => $catData['description']]);
                }

                foreach (($catData['answers'] ?? []) as $index => $ansData) {
                    $aliases = $ansData['aliases'] ?? null;
                    if ($aliases !== null) {
                        DB::table('answers')
                            ->whereIn('category_id', $matchingCategoryIds)
                            ->where('position', $index + 1)
                            ->update(['aliases' => $aliases]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        // Data sync only; no destructive rollback
    }
};
