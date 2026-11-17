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
        Schema::create('tournament_basketball_teams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tournament_id')->constrained('tournaments')->cascadeOnDelete();
            $table->foreignId('basketball_team_id')->constrained('basketball_teams')->cascadeOnDelete();
            $table->timestamp('registered_at')->useCurrent();
            $table->string('status', 30)->default('ACTIVE');
            $table->timestamps();

            $table->unique(['tournament_id', 'basketball_team_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tournament_basketball_teams');
    }
};
