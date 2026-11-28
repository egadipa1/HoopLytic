<?php

namespace App\Services;

use App\Enums\EventRole;
use App\Enums\EventType;
use App\Models\Game;
use App\Models\GameEvent;
use App\Models\GamePlayer;
use App\Models\GameTeam;
use Illuminate\Support\Collection;

class StatisticsCalculator
{
    /**
     * Subtypes counted toward Team Fouls.
     *
     * @var list<string>
     */
    private const TEAM_FOUL_SUBTYPES = [
        'Personal Foul',
        'Offensive Foul',
    ];

    /**
     * Free-throw subtypes excluded from field goal calculations.
     *
     * @var list<string>
     */
    private const FREE_THROW_SUBTYPES = [
        'Free Throw Made',
        'Free Throw Missed',
    ];

    /**
     * Calculate box score statistics for a single game player from game events.
     *
     * @param  iterable<int, GameEvent>  $events
     * @return array<string, int|float>
     */
    public function calculatePlayerStats(iterable $events, int $gamePlayerId): array
    {
        $activeEvents = $this->filterActiveEvents($events);
        $shooterTeamMap = $this->buildShooterTeamMap($activeEvents);

        $playerEvents = $activeEvents->filter(
            fn (GameEvent $event): bool => $event->game_player_id === $gamePlayerId
        );

        return $this->aggregateEvents($playerEvents, $shooterTeamMap, includeTeamFouls: false);
    }

    /**
     * Calculate aggregated statistics for a single game team from game events.
     *
     * @param  iterable<int, GameEvent>  $events
     * @return array<string, int|float>
     */
    public function calculateTeamStats(iterable $events, int $gameTeamId): array
    {
        $activeEvents = $this->filterActiveEvents($events);
        $shooterTeamMap = $this->buildShooterTeamMap($activeEvents);

        $teamEvents = $activeEvents->filter(
            fn (GameEvent $event): bool => $event->game_team_id === $gameTeamId
        );

        return $this->aggregateEvents($teamEvents, $shooterTeamMap, includeTeamFouls: true);
    }

    /**
     * Calculate full team and player box score statistics for a game.
     *
     * @param  iterable<int, GameEvent>  $events
     * @return array{
     *     game_id: int,
     *     teams: array<string, array<string, mixed>>,
     *     players: array<string, list<array<string, mixed>>>
     * }
     */
    public function calculateGameStats(Game $game, iterable $events): array
    {
        $activeEvents = $this->filterActiveEvents($events);
        $shooterTeamMap = $this->buildShooterTeamMap($activeEvents);

        $teams = [];
        $players = [];

        /** @var GameTeam $gameTeam */
        foreach ($game->gameTeams as $gameTeam) {
            $sideKey = $gameTeam->side;

            $teamEvents = $activeEvents->filter(
                fn (GameEvent $event): bool => $event->game_team_id === $gameTeam->id
            );

            $teams[$sideKey] = [
                'game_team_id' => $gameTeam->id,
                'side' => $gameTeam->side,
                'team_name' => $gameTeam->team_name_snapshot,
                'short_name' => $gameTeam->short_name_snapshot,
                'stats' => $this->aggregateEvents($teamEvents, $shooterTeamMap, includeTeamFouls: true),
            ];

            $teamPlayers = [];

            /** @var GamePlayer $gamePlayer */
            foreach ($gameTeam->gamePlayers as $gamePlayer) {
                $playerEvents = $activeEvents->filter(
                    fn (GameEvent $event): bool => $event->game_player_id === $gamePlayer->id
                );

                $teamPlayers[] = [
                    'game_player_id' => $gamePlayer->id,
                    'jersey_number' => $gamePlayer->jersey_number_snapshot,
                    'player_name' => $gamePlayer->player_name_snapshot,
                    'is_captain' => $gamePlayer->is_captain,
                    'is_starter' => $gamePlayer->is_starter,
                    'stats' => $this->aggregateEvents($playerEvents, $shooterTeamMap, includeTeamFouls: false),
                ];
            }

            $players[$sideKey] = $teamPlayers;
        }

        return [
            'game_id' => $game->id,
            'teams' => $teams,
            'players' => $players,
        ];
    }

    /**
     * Filter out voided events and events belonging to voided plays.
     *
     * @param  iterable<int, GameEvent>  $events
     * @return Collection<int, GameEvent>
     */
    private function filterActiveEvents(iterable $events): Collection
    {
        $collection = $events instanceof Collection ? $events : collect($events);

        return $collection->filter(function (GameEvent $event): bool {
            if ($event->voided_at !== null) {
                return false;
            }

            if ($event->relationLoaded('gamePlay') && $event->gamePlay !== null && $event->gamePlay->voided_at !== null) {
                return false;
            }

            return true;
        })->values();
    }

    /**
     * Map play_id to the shooting team's game_team_id from primary MISSED events.
     *
     * @param  Collection<int, GameEvent>  $activeEvents
     * @return array<int, int|null>
     */
    private function buildShooterTeamMap(Collection $activeEvents): array
    {
        $map = [];

        foreach ($activeEvents as $event) {
            if ($event->event_role === EventRole::Primary && $event->event_type === EventType::Missed) {
                $map[$event->play_id] = $event->game_team_id;
            }
        }

        return $map;
    }

    /**
     * Aggregate active events into the standard 12-group box score metrics.
     *
     * @param  Collection<int, GameEvent>  $events
     * @param  array<int, int|null>  $shooterTeamMap
     * @return array<string, int|float>
     */
    private function aggregateEvents(Collection $events, array $shooterTeamMap, bool $includeTeamFouls): array
    {
        $pts = 0;
        $onePm = 0;
        $onePa = 0;
        $twoPm = 0;
        $twoPa = 0;
        $ftm = 0;
        $fta = 0;
        $oreb = 0;
        $dreb = 0;
        $ast = 0;
        $stl = 0;
        $to = 0;
        $pf = 0;
        $teamFouls = 0;

        foreach ($events as $event) {
            $pts += (int) $event->points_awarded;

            if ($event->event_role === EventRole::Primary) {
                if (
                    in_array($event->event_type, [EventType::Made, EventType::Missed], true)
                    && ! in_array($event->event_subtype, self::FREE_THROW_SUBTYPES, true)
                ) {
                    $isMade = $event->event_type === EventType::Made;

                    if ($event->shot_value === 1) {
                        $onePa++;
                        if ($isMade) {
                            $onePm++;
                        }
                    } elseif ($event->shot_value === 2) {
                        $twoPa++;
                        if ($isMade) {
                            $twoPm++;
                        }
                    }
                } elseif ($event->event_type === EventType::Turnover) {
                    $to++;
                } elseif ($event->event_type === EventType::Foul) {
                    $pf++;

                    if ($includeTeamFouls && $this->isTeamFoulSubtype($event->event_subtype)) {
                        $teamFouls++;
                    }
                }

                continue;
            }

            if ($event->event_role === EventRole::FreeThrow) {
                $fta++;

                if ($this->isFreeThrowMade($event)) {
                    $ftm++;
                }

                continue;
            }

            if ($event->event_role === EventRole::Rebound) {
                if ($this->isOffensiveRebound($event, $shooterTeamMap)) {
                    $oreb++;
                } else {
                    $dreb++;
                }

                continue;
            }

            if ($event->event_role === EventRole::Assist) {
                $ast++;

                continue;
            }

            if ($event->event_role === EventRole::Steal) {
                $stl++;
            }
        }

        $fgm = $onePm + $twoPm;
        $fga = $onePa + $twoPa;
        $reb = $oreb + $dreb;

        $stats = [
            'pts' => $pts,
            'fgm' => $fgm,
            'fga' => $fga,
            'fg_pct' => $this->calculatePercentage($fgm, $fga),
            'one_pm' => $onePm,
            'one_pa' => $onePa,
            'one_p_pct' => $this->calculatePercentage($onePm, $onePa),
            'two_pm' => $twoPm,
            'two_pa' => $twoPa,
            'two_p_pct' => $this->calculatePercentage($twoPm, $twoPa),
            'ftm' => $ftm,
            'fta' => $fta,
            'ft_pct' => $this->calculatePercentage($ftm, $fta),
            'oreb' => $oreb,
            'dreb' => $dreb,
            'reb' => $reb,
            'ast' => $ast,
            'stl' => $stl,
            'to' => $to,
            'pf' => $pf,
        ];

        if ($includeTeamFouls) {
            $stats['team_fouls'] = $teamFouls;
        }

        return $stats;
    }

    /**
     * Determine whether a free-throw related event was made.
     */
    private function isFreeThrowMade(GameEvent $event): bool
    {
        if (strtoupper((string) $event->result) === 'MADE') {
            return true;
        }

        return $event->event_subtype === 'Free Throw Made';
    }

    /**
     * Determine whether a rebound event is an offensive rebound.
     *
     * @param  array<int, int|null>  $shooterTeamMap
     */
    private function isOffensiveRebound(GameEvent $event, array $shooterTeamMap): bool
    {
        $subtype = strtolower(trim((string) $event->event_subtype));

        if ($subtype === 'offensive rebound') {
            return true;
        }

        if ($subtype === 'defensive rebound') {
            return false;
        }

        $shooterTeamId = $shooterTeamMap[$event->play_id] ?? null;

        return $shooterTeamId !== null && $event->game_team_id === $shooterTeamId;
    }

    /**
     * Determine whether a foul subtype counts toward Team Fouls.
     */
    private function isTeamFoulSubtype(?string $subtype): bool
    {
        if ($subtype === null) {
            return false;
        }

        return in_array($subtype, self::TEAM_FOUL_SUBTYPES, true);
    }

    /**
     * Calculate shooting percentage rounded to 1 decimal place, returning 0.0 when attempts are zero.
     */
    private function calculatePercentage(int $made, int $attempted): float
    {
        if ($attempted === 0) {
            return 0.0;
        }

        return round(($made / $attempted) * 100, 1);
    }
}
