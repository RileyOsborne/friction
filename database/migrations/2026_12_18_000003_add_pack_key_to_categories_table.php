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
            $table->string('pack_key', 64)->nullable()->index()->after('is_starter');
        });

        // Tag all existing starter pack rows as belonging to the 'starter' pack
        DB::table('categories')
            ->where('is_starter', true)
            ->whereNull('pack_key')
            ->update(['pack_key' => 'starter']);
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropIndex(['pack_key']);
            $table->dropColumn('pack_key');
        });
    }
};
