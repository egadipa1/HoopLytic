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

            $table->index('basketball_team_id');
        });

        // Enforce unique jersey number per team for active players only (deleted_at IS NULL)
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE UNIQUE INDEX players_team_jersey_unique ON players (basketball_team_id, jersey_number) WHERE deleted_at IS NULL');
        } else {
            Schema::table('players', function (Blueprint $table) {
                $table->unique(['basketball_team_id', 'jersey_number']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS players_team_jersey_unique');
        }

        Schema::dropIfExists('players');
    }
};
