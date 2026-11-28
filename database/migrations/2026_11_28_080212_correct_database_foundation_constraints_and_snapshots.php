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
        Schema::table('basketball_teams', function (Blueprint $table) {
            $table->string('short_name', 5)->change();
        });

        Schema::table('games', function (Blueprint $table) {
            $table->dropForeign(['created_by']);
            $table->unsignedBigInteger('created_by')->nullable()->change();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::table('game_teams', function (Blueprint $table) {
            $table->string('short_name_snapshot', 5)->nullable()->change();
            $table->string('secondary_color_snapshot', 7)->nullable()->after('team_color_snapshot');
        });

        Schema::table('game_plays', function (Blueprint $table) {
            $table->dropForeign(['created_by']);
            $table->unsignedBigInteger('created_by')->nullable()->change();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::table('game_events', function (Blueprint $table) {
            $table->dropForeign(['game_team_id']);
            $table->foreign('game_team_id')->references('id')->on('game_teams')->nullOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE UNIQUE INDEX game_teams_game_basketball_team_unique ON game_teams (game_id, basketball_team_id) WHERE basketball_team_id IS NOT NULL');
            DB::statement('CREATE UNIQUE INDEX game_players_game_team_player_unique ON game_players (game_team_id, player_id) WHERE player_id IS NOT NULL');
            DB::statement('CREATE UNIQUE INDEX game_officials_game_official_unique ON game_officials (game_id, official_id) WHERE official_id IS NOT NULL');
        } else {
            Schema::table('game_teams', function (Blueprint $table) {
                $table->unique(['game_id', 'basketball_team_id'], 'game_teams_game_basketball_team_unique');
            });

            Schema::table('game_players', function (Blueprint $table) {
                $table->unique(['game_team_id', 'player_id'], 'game_players_game_team_player_unique');
            });

            Schema::table('game_officials', function (Blueprint $table) {
                $table->unique(['game_id', 'official_id'], 'game_officials_game_official_unique');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS game_teams_game_basketball_team_unique');
            DB::statement('DROP INDEX IF EXISTS game_players_game_team_player_unique');
            DB::statement('DROP INDEX IF EXISTS game_officials_game_official_unique');
        } else {
            Schema::table('game_teams', function (Blueprint $table) {
                $table->dropUnique('game_teams_game_basketball_team_unique');
            });

            Schema::table('game_players', function (Blueprint $table) {
                $table->dropUnique('game_players_game_team_player_unique');
            });

            Schema::table('game_officials', function (Blueprint $table) {
                $table->dropUnique('game_officials_game_official_unique');
            });
        }

        Schema::table('game_events', function (Blueprint $table) {
            $table->dropForeign(['game_team_id']);
            $table->foreign('game_team_id')->references('id')->on('game_teams')->cascadeOnDelete();
        });

        Schema::table('game_plays', function (Blueprint $table) {
            $table->dropForeign(['created_by']);
            $table->unsignedBigInteger('created_by')->nullable(false)->change();
            $table->foreign('created_by')->references('id')->on('users');
        });

        Schema::table('game_teams', function (Blueprint $table) {
            $table->dropColumn('secondary_color_snapshot');
            $table->string('short_name_snapshot', 10)->nullable()->change();
        });

        Schema::table('games', function (Blueprint $table) {
            $table->dropForeign(['created_by']);
            $table->unsignedBigInteger('created_by')->nullable(false)->change();
            $table->foreign('created_by')->references('id')->on('users')->cascadeOnDelete();
        });

        Schema::table('basketball_teams', function (Blueprint $table) {
            $table->string('short_name', 10)->change();
        });
    }
};
