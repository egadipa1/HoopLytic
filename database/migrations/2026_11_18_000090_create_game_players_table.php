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
        Schema::create('game_players', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_team_id')->constrained('game_teams')->cascadeOnDelete();
            $table->foreignId('player_id')->nullable()->constrained('players')->nullOnDelete();
            $table->string('player_name_snapshot');
            $table->string('jersey_number_snapshot', 4);
            $table->string('photo_snapshot')->nullable();
            $table->string('position_snapshot', 50)->nullable();
            $table->boolean('is_captain')->default(false);
            $table->boolean('is_starter')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['game_team_id', 'jersey_number_snapshot']);
            $table->index('game_team_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('game_players');
    }
};
