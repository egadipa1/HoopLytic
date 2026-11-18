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
        Schema::create('game_possession_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained('games')->cascadeOnDelete();
            $table->foreignId('play_id')->nullable()->constrained('game_plays')->cascadeOnDelete();
            $table->foreignId('game_period_id')->nullable()->constrained('game_periods')->nullOnDelete();
            $table->integer('clock_seconds')->nullable();
            $table->foreignId('from_game_team_id')->nullable()->constrained('game_teams')->nullOnDelete();
            $table->foreignId('to_game_team_id')->nullable()->constrained('game_teams')->nullOnDelete();
            $table->string('change_source', 30);
            $table->string('reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();

            $table->index('game_id');
            $table->index('play_id');
            $table->index(['game_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('game_possession_changes');
    }
};
