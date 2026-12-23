<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('answers', 'aliases')) {
            Schema::table('answers', function (Blueprint $table) {
                $table->text('aliases')->nullable()->after('stat');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('answers', 'aliases')) {
            Schema::table('answers', function (Blueprint $table) {
                $table->dropColumn('aliases');
            });
        }
    }
};
