<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('game_plays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained('games')->cascadeOnDelete();
            $table->foreignId('game_period_id')->constrained('game_periods')->cascadeOnDelete();
            $table->integer('sequence_number');
            $table->integer('clock_seconds');
            $table->integer('score_team_a_before')->default(0);
            $table->integer('score_team_b_before')->default(0);
            $table->integer('score_team_a_after')->default(0);
            $table->integer('score_team_b_after')->default(0);
            $table->foreignId('possession_before_game_team_id')->nullable()->constrained('game_teams')->nullOnDelete();
            $table->foreignId('possession_after_game_team_id')->nullable()->constrained('game_teams')->nullOnDelete();
            $table->string('idempotency_key', 64)->nullable()->unique();
            $table->foreignId('created_by')->constrained('users');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('voided_at')->nullable();
            $table->text('correction_reason')->nullable();

            $table->unique(['game_id', 'sequence_number']);
            $table->index(['game_id', 'game_period_id', 'sequence_number']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('game_plays');
    }
};
