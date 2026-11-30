<?php

namespace App\Services;

use App\Models\Game;
use App\Models\GameEvent;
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
}
