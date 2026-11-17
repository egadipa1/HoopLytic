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
        Schema::create('games', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->foreignId('tournament_id')->nullable()->constrained('tournaments')->nullOnDelete();
            $table->string('game_number', 50)->nullable();
            $table->string('competition_name')->nullable();
            $table->timestampTz('scheduled_at')->nullable();
            $table->string('venue')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('court', 50)->nullable();
            $table->string('country', 100)->nullable();
            $table->string('game_mode', 20)->default('REGULAR');
            $table->integer('periods_count')->default(1);
            $table->integer('period_duration_seconds')->default(600);
            $table->integer('target_score')->default(21);
            $table->integer('overtime_target_points')->default(2);
            $table->boolean('is_overtime')->default(false);
            $table->integer('timeout_limit')->default(1);
            $table->boolean('coach_enabled')->default(false);
            $table->string('status', 30)->default('DRAFT');
            $table->integer('current_period_number')->default(1);
            $table->integer('clock_remaining_seconds')->default(600);
            $table->boolean('clock_running')->default(false);
            $table->timestampTz('clock_updated_at')->nullable();
            $table->unsignedBigInteger('possession_game_team_id')->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->timestamps();

            $table->index('created_by');
            $table->index('tournament_id');
            $table->index('status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('games');
    }
};
