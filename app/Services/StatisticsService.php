<?php

namespace App\Services;

use App\Models\Game;
use App\Models\GameEvent;
use App\Models\GamePlay;
use App\Models\GamePlayer;
use App\Models\GameTeam;
use Illuminate\Database\Eloquent\Collection;

class StatisticsService
{
    public function __construct(public StatisticsCalculator $calculator) {}

    /**
     * Fetch all active (non-voided) events belonging to active plays in the given game.
     *
     * @return Collection<int, GameEvent>
     */
    public function getGameEvents(Game $game): Collection
    {
        return GameEvent::query()
            ->active()
            ->whereHas('gamePlay', function ($query) use ($game): void {
                $query->where('game_id', $game->id)->active();
            })
            ->with('gamePlay.gamePeriod:id,period_number,period_type')
            ->get();
    }

    /**
     * Get calculated box score statistics for a single game player.
     *
     * @return array<string, int|float>
     */
    public function getPlayerStats(Game $game, GamePlayer $gamePlayer): array
    {
        $events = $this->getGameEvents($game);

        return $this->calculator->calculatePlayerStats($events, $gamePlayer->id);
    }

    /**
     * Get calculated team statistics (including team_fouls) for a single game team.
     *
     * @return array<string, int|float>
     */
    public function getTeamStats(Game $game, GameTeam $gameTeam): array
    {
        $events = $this->getGameEvents($game);

        return $this->calculator->calculateTeamStats($events, $gameTeam->id);
    }

    /**
     * Get full game statistics including both teams and all player box scores.
     *
     * @return array{
     *     game_id: int,
     *     teams: array<string, array<string, mixed>>,
     *     players: array<string, list<array<string, mixed>>>
     * }
     */
    public function getGameStatistics(Game $game): array
    {
        $game->loadMissing([
            'gameTeams.gamePlayers',
        ]);

        $events = $this->getGameEvents($game);

        return $this->calculator->calculateGameStats($game, $events);
    }

    /**
     * Get shot chart locations, 7-zone breakdown, and summary analytics for a game.
     *
     * @return array{
     *     game_id: int,
     *     shots: list<array<string, mixed>>,
     *     zones: list<array<string, mixed>>,
     *     summary: array<string, mixed>
     * }
     */
    public function getShotChartAnalytics(
        Game $game,
        ?int $gameTeamId = null,
        ?int $gamePlayerId = null,
        ?int $gamePeriodId = null,
    ): array {
        $game->loadMissing([
            'gameTeams.gamePlayers',
        ]);

        $events = $this->getGameEvents($game);

        return $this->calculator->calculateShotChartAnalytics(
            game: $game,
            events: $events,
            gameTeamId: $gameTeamId,
            gamePlayerId: $gamePlayerId,
            gamePeriodId: $gamePeriodId,
        );
    }

    /**
     * Get match comparison metrics (Scoring Breakdown & Game Performance).
     *
     * @return array<string, mixed>
     */
    public function getMatchComparison(Game $game): array
    {
        $game->loadMissing([
            'gameTeams.gamePlayers',
        ]);

        $plays = GamePlay::query()
            ->where('game_id', $game->id)
            ->active()
            ->orderBy('sequence_number')
            ->orderBy('id')
            ->get();

        $events = $this->getGameEvents($game);

        return $this->calculator->calculateMatchComparison($game, $plays, $events);
    }

    /**
     * Aggregate Shot Chart & 7-Zone Analytics across multiple selected games in a workspace.
     *
     * @param  list<int>  $gameIds
     * @return array{
     *     games_count: int,
     *     shots: list<array<string, mixed>>,
     *     zones: list<array<string, mixed>>,
     *     summary: array<string, mixed>
     * }
     */
    public function getMultiGameShotChartAnalytics(array $gameIds, int $workspaceId): array
    {
        $games = Game::query()
            ->forWorkspace($workspaceId)
            ->whereIn('id', $gameIds)
            ->with('gameTeams.gamePlayers')
            ->get();

        $allShots = [];
        $unlocatedCount = 0;
        $madeLocated = 0;
        $missedLocated = 0;
        $totalLocatedPoints = 0;

        $zoneBuckets = [];
        foreach (StatisticsCalculator::SHOT_ZONES as $zoneName) {
            $zoneBuckets[$zoneName] = [
                'zone' => $zoneName,
                'fga' => 0,
                'fgm' => 0,
                'fg_pct' => 0.0,
                'points' => 0,
                'points_per_fga' => 0.0,
            ];
        }

        foreach ($games as $game) {
            $analytics = $this->getShotChartAnalytics($game);

            foreach ($analytics['shots'] as $shot) {
                $allShots[] = $shot;
            }

            $unlocatedCount += (int) $analytics['summary']['unlocated_shots_count'];
            $madeLocated += (int) $analytics['summary']['made_located_shots'];
            $missedLocated += (int) $analytics['summary']['missed_located_shots'];
            $totalLocatedPoints += (int) $analytics['summary']['total_located_points'];

            foreach ($analytics['zones'] as $zoneRow) {
                $name = $zoneRow['zone'];
                $zoneBuckets[$name]['fga'] += (int) $zoneRow['fga'];
                $zoneBuckets[$name]['fgm'] += (int) $zoneRow['fgm'];
                $zoneBuckets[$name]['points'] += (int) $zoneRow['points'];
            }
        }

        $zones = [];
        $mostAttemptedZone = null;
        $maxAttempts = 0;
        $highestFgZone = null;
        $maxFgPct = -1.0;

        foreach ($zoneBuckets as $bucket) {
            $fga = $bucket['fga'];
            $fgm = $bucket['fgm'];
            $pts = $bucket['points'];
            $fgPct = $fga > 0 ? round(($fgm / $fga) * 100, 1) : 0.0;
            $ptsPerFga = $fga > 0 ? round($pts / $fga, 2) : 0.0;

            $bucket['fg_pct'] = $fgPct;
            $bucket['points_per_fga'] = $ptsPerFga;
            $zones[] = $bucket;

            if ($fga > $maxAttempts) {
                $maxAttempts = $fga;
                $mostAttemptedZone = $bucket['zone'];
            }

            if ($fga > 0 && $fgPct > $maxFgPct) {
                $maxFgPct = $fgPct;
                $highestFgZone = $bucket['zone'];
            }
        }

        $totalLocated = $madeLocated + $missedLocated;

        return [
            'games_count' => $games->count(),
            'shots' => $allShots,
            'zones' => $zones,
            'summary' => [
                'total_located_shots' => $totalLocated,
                'made_located_shots' => $madeLocated,
                'missed_located_shots' => $missedLocated,
                'overall_fg_pct' => $totalLocated > 0 ? round(($madeLocated / $totalLocated) * 100, 1) : 0.0,
                'total_located_points' => $totalLocatedPoints,
                'unlocated_shots_count' => $unlocatedCount,
                'most_attempted_zone' => $mostAttemptedZone,
                'highest_fg_pct_zone' => $highestFgZone,
            ],
        ];
    }
}
