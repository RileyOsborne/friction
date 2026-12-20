<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('player_answers', function (Blueprint $table) {
            $table->dropUnique(['round_id', 'answer_id']);
            $table->index(['round_id', 'answer_id']);
        });
    }

    public function down(): void
    {
        Schema::table('player_answers', function (Blueprint $table) {
            $table->dropIndex(['round_id', 'answer_id']);
            $table->unique(['round_id', 'answer_id']);
        });
    }
};
