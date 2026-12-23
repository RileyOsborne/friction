<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('team_suggestion_votes')) {
            return;
        }

        if (Schema::hasColumn('team_suggestion_votes', 'rank')) {
            return;
        }

        // Preserve existing rows and rebuild with ranked-choice unique constraints (SQLite-safe)
        $existing = DB::table('team_suggestion_votes')->get()->all();

        Schema::drop('team_suggestion_votes');

        Schema::create('team_suggestion_votes', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('round_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('team_suggestion_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('team_member_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('rank')->default(1);
            $table->timestamps();

            $table->unique(['round_id', 'team_member_id', 'team_suggestion_id'], 'tsv_round_member_suggestion_unique');
            $table->unique(['round_id', 'team_member_id', 'rank'], 'tsv_round_member_rank_unique');
            $table->index('team_suggestion_id', 'tsv_suggestion_id_idx');
        });

        foreach ($existing as $row) {
            DB::table('team_suggestion_votes')->insert([
                'id' => $row->id,
                'round_id' => $row->round_id,
                'team_suggestion_id' => $row->team_suggestion_id,
                'team_member_id' => $row->team_member_id,
                'rank' => 1,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ]);
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('team_suggestion_votes') || !Schema::hasColumn('team_suggestion_votes', 'rank')) {
            return;
        }

        $firstChoices = DB::table('team_suggestion_votes')->where('rank', 1)->get()->all();
        Schema::rename('team_suggestion_votes', 'team_suggestion_votes_old');

        Schema::create('team_suggestion_votes', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('round_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('team_suggestion_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('team_member_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['round_id', 'team_member_id']);
            $table->index('team_suggestion_id');
        });

        foreach ($firstChoices as $row) {
            DB::table('team_suggestion_votes')->insert([
                'id' => $row->id,
                'round_id' => $row->round_id,
                'team_suggestion_id' => $row->team_suggestion_id,
                'team_member_id' => $row->team_member_id,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ]);
        }

        Schema::drop('team_suggestion_votes_old');
    }
};
