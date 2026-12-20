<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('games', 'show_join_overlay')) {
            Schema::table('games', function (Blueprint $table) {
                $table->boolean('show_join_overlay')->default(false)->after('show_rules');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('games', 'show_join_overlay')) {
            Schema::table('games', function (Blueprint $table) {
                $table->dropColumn('show_join_overlay');
            });
        }
    }
};
