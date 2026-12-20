<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('games', 'mode')) {
            Schema::table('games', function (Blueprint $table) {
                $table->string('mode', 20)->default('classic')->after('status');
            });
        }
        if (!Schema::hasColumn('games', 'allow_duplicates')) {
            Schema::table('games', function (Blueprint $table) {
                $table->boolean('allow_duplicates')->default(false)->after('mode');
            });
        }

        if (!Schema::hasTable('round_doubles')) {
            Schema::create('round_doubles', function (Blueprint $table) {
                $table->ulid('id')->primary();
                $table->foreignUlid('round_id')->constrained()->cascadeOnDelete();
                $table->foreignUlid('player_id')->constrained()->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['round_id', 'player_id']);
            });
        }

        if (!Schema::hasTable('team_members')) {
            Schema::create('team_members', function (Blueprint $table) {
                $table->ulid('id')->primary();
                $table->foreignUlid('game_id')->constrained()->cascadeOnDelete();
                $table->foreignUlid('player_id')->nullable()->constrained()->nullOnDelete();
                $table->string('name', 100);
                $table->string('session_token', 64)->nullable()->unique();
                $table->string('user_agent')->nullable();
                $table->timestamp('last_seen_at')->nullable();
                $table->timestamp('removed_at')->nullable();
                $table->timestamps();

                $table->index(['game_id', 'player_id']);
            });
        }

        if (!Schema::hasTable('team_round_signals')) {
            Schema::create('team_round_signals', function (Blueprint $table) {
                $table->ulid('id')->primary();
                $table->foreignUlid('round_id')->constrained()->cascadeOnDelete();
                $table->foreignUlid('player_id')->constrained()->cascadeOnDelete();
                $table->foreignUlid('team_member_id')->constrained()->cascadeOnDelete();
                $table->string('confidence', 16)->nullable(); // low, medium, high
                $table->boolean('vote_double')->default(false);
                $table->timestamps();

                $table->unique(['round_id', 'team_member_id']);
                $table->index(['round_id', 'player_id']);
            });
        }

        if (!Schema::hasTable('team_suggestions')) {
            Schema::create('team_suggestions', function (Blueprint $table) {
                $table->ulid('id')->primary();
                $table->foreignUlid('round_id')->constrained()->cascadeOnDelete();
                $table->foreignUlid('player_id')->constrained()->cascadeOnDelete();
                $table->foreignUlid('team_member_id')->constrained()->cascadeOnDelete();
                $table->string('text', 255);
                $table->string('confidence', 16)->default('guess'); // guess, confident, certain
                $table->timestamps();

                $table->index(['round_id', 'player_id']);
            });
        }

        if (!Schema::hasTable('team_suggestion_votes')) {
            Schema::create('team_suggestion_votes', function (Blueprint $table) {
                $table->ulid('id')->primary();
                $table->foreignUlid('round_id')->constrained()->cascadeOnDelete();
                $table->foreignUlid('team_suggestion_id')->constrained()->cascadeOnDelete();
                $table->foreignUlid('team_member_id')->constrained()->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['round_id', 'team_member_id']);
                $table->index('team_suggestion_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('team_suggestion_votes');
        Schema::dropIfExists('team_suggestions');
        Schema::dropIfExists('team_round_signals');
        Schema::dropIfExists('team_members');
        Schema::dropIfExists('round_doubles');

        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn(['mode', 'allow_duplicates']);
        });
    }
};
