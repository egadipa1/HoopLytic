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
        Schema::table('tournaments', function (Blueprint $table) {
            $table->foreignId('team_id')
                ->nullable()
                ->after('id')
                ->constrained('teams')
                ->nullOnDelete();
            $table->index('team_id');
        });

        Schema::table('games', function (Blueprint $table) {
            $table->foreignId('team_id')
                ->nullable()
                ->after('id')
                ->constrained('teams')
                ->nullOnDelete();
            $table->index('team_id');
        });

        Schema::table('basketball_teams', function (Blueprint $table) {
            $table->foreignId('team_id')
                ->nullable()
                ->after('id')
                ->constrained('teams')
                ->nullOnDelete();
            $table->boolean('is_regular_team')
                ->default(false)
                ->after('logo');
            $table->index(['team_id', 'is_regular_team']);
        });

        Schema::table('officials', function (Blueprint $table) {
            $table->foreignId('team_id')
                ->nullable()
                ->after('id')
                ->constrained('teams')
                ->nullOnDelete();
            $table->index('team_id');
        });

        $this->backfillSingleWorkspaceOwnership();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('officials', function (Blueprint $table) {
            $table->dropForeign(['team_id']);
            $table->dropIndex(['team_id']);
            $table->dropColumn('team_id');
        });

        Schema::table('basketball_teams', function (Blueprint $table) {
            $table->dropForeign(['team_id']);
            $table->dropIndex(['team_id', 'is_regular_team']);
            $table->dropColumn(['team_id', 'is_regular_team']);
        });

        Schema::table('games', function (Blueprint $table) {
            $table->dropForeign(['team_id']);
            $table->dropIndex(['team_id']);
            $table->dropColumn('team_id');
        });

        Schema::table('tournaments', function (Blueprint $table) {
            $table->dropForeign(['team_id']);
            $table->dropIndex(['team_id']);
            $table->dropColumn('team_id');
        });
    }

    /**
     * Backfill workspace team_id only when the owner belongs to a single workspace.
     * Records owned by multi-workspace users are left NULL rather than guessed.
     */
    private function backfillSingleWorkspaceOwnership(): void
    {
        $singleTeamByUser = DB::table('team_members')
            ->select('user_id', DB::raw('MIN(team_id) as sole_team_id'))
            ->groupBy('user_id')
            ->havingRaw('COUNT(*) = 1')
            ->pluck('sole_team_id', 'user_id');

        foreach ($singleTeamByUser as $userId => $teamId) {
            DB::table('tournaments')
                ->whereNull('team_id')
                ->where('created_by', $userId)
                ->update(['team_id' => $teamId]);

            DB::table('games')
                ->whereNull('team_id')
                ->where('created_by', $userId)
                ->update(['team_id' => $teamId]);

            DB::table('basketball_teams')
                ->whereNull('team_id')
                ->where('user_id', $userId)
                ->update(['team_id' => $teamId]);

            DB::table('officials')
                ->whereNull('team_id')
                ->where('user_id', $userId)
                ->update(['team_id' => $teamId]);
        }

        // Align tournament games to their tournament's workspace when provable
        $tournamentsWithWorkspace = DB::table('tournaments')
            ->whereNotNull('team_id')
            ->pluck('team_id', 'id');

        foreach ($tournamentsWithWorkspace as $tournamentId => $teamId) {
            DB::table('games')
                ->whereNull('team_id')
                ->where('tournament_id', $tournamentId)
                ->update(['team_id' => $teamId]);
        }

        // Existing basketball teams not attached to any tournament are regular teams
        $tournamentTeamIds = DB::table('tournament_basketball_teams')
            ->distinct()
            ->pluck('basketball_team_id');

        DB::table('basketball_teams')
            ->when($tournamentTeamIds->isNotEmpty(), fn ($query) => $query->whereNotIn('id', $tournamentTeamIds))
            ->update(['is_regular_team' => true]);
    }
};
