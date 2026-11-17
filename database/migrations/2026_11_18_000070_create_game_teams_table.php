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
        Schema::create('game_teams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained('games')->cascadeOnDelete();
            $table->foreignId('basketball_team_id')->nullable()->constrained('basketball_teams')->nullOnDelete();
            $table->string('side', 2);
            $table->string('team_name_snapshot');
            $table->string('short_name_snapshot', 10)->nullable();
            $table->string('team_color_snapshot', 7)->default('#1E40AF');
            $table->string('logo_snapshot')->nullable();
            $table->string('coach_name_snapshot')->nullable();
            $table->integer('final_score')->default(0);
            $table->timestamps();

            $table->unique(['game_id', 'side']);
            $table->index('game_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('game_teams');
    }
};
