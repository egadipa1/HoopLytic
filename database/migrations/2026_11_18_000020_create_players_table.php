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
        Schema::create('players', function (Blueprint $table) {
            $table->id();
            $table->foreignId('basketball_team_id')->constrained('basketball_teams')->cascadeOnDelete();
            $table->string('name');
            $table->string('jersey_number', 4);
            $table->string('photo')->nullable();
            $table->string('position', 50)->nullable();
            $table->boolean('is_captain')->default(false);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['basketball_team_id', 'jersey_number', 'deleted_at']);
            $table->index('basketball_team_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('players');
    }
};
