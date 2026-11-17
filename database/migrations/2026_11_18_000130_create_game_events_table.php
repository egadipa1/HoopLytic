<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('game_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('play_id')->constrained('game_plays')->cascadeOnDelete();
            $table->foreignId('game_team_id')->nullable()->constrained('game_teams')->cascadeOnDelete();
            $table->foreignId('game_player_id')->nullable()->constrained('game_players')->nullOnDelete();
            $table->string('event_role', 30);
            $table->string('event_type', 30)->nullable();
            $table->string('event_subtype', 50)->nullable();
            $table->foreignId('related_game_player_id')->nullable()->constrained('game_players')->nullOnDelete();
            $table->smallInteger('shot_value')->nullable();
            $table->smallInteger('points_awarded')->default(0);
            $table->string('result', 20)->nullable();
            $table->decimal('court_x', 5, 2)->nullable();
            $table->decimal('court_y', 5, 2)->nullable();
            $table->integer('sequence_number')->default(1);
            $table->jsonb('metadata')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('voided_at')->nullable();
            $table->text('correction_reason')->nullable();

            $table->index(['play_id', 'sequence_number']);
            $table->index('game_team_id');
            $table->index('game_player_id');
        });

        // Add PostgreSQL check constraints if running on pgsql
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE game_events ADD CONSTRAINT chk_game_events_role_type CHECK ((event_role = 'PRIMARY' AND event_type IS NOT NULL) OR (event_role != 'PRIMARY' AND event_type IS NULL))");
            DB::statement("ALTER TABLE game_events ADD CONSTRAINT chk_game_events_court_x CHECK (court_x IS NULL OR (court_x >= 0 AND court_x <= 100))");
            DB::statement("ALTER TABLE game_events ADD CONSTRAINT chk_game_events_court_y CHECK (court_y IS NULL OR (court_y >= 0 AND court_y <= 100))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('game_events');
    }
};
