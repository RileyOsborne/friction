<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->string('source')->nullable()->after('title');
            $table->string('as_of')->nullable()->after('source');
        });

        // Backfill source, as_of, and cleaned description onto any already-imported starter categories
        $starterPath = database_path('data/starter-pack.php');
        if (file_exists($starterPath)) {
            $starterData = require $starterPath;
            foreach ($starterData['categories'] ?? [] as $cat) {
                if (empty($cat['title'])) {
                    continue;
                }
                DB::table('categories')
                    ->where('is_starter', true)
                    ->where('title', $cat['title'])
                    ->update([
                        'source' => $cat['source'] ?? null,
                        'as_of' => $cat['as_of'] ?? null,
                        'description' => $cat['description'] ?? null,
                    ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn(['source', 'as_of']);
        });
    }
};
