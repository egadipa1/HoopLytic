<?php

namespace App\Services;

use App\Enums\EventRole;
use App\Enums\EventType;
use App\Models\Game;
use App\Models\GameEvent;
use App\Models\GamePlay;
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
     * Canonical 7 FIBA 3x3 half-court shooting zones.
     *
     * @var list<string>
     */
    public const SHOT_ZONES = [
        'Restricted Area',
        'Left Paint',
        'Right Paint',
        'Left Wing',
        'Right Wing',
        'Top of Key',
        'Beyond Arc',
    ];

    /**
     * Classify normalized (0-100) court coordinates into one of the 7 half-court zones.
     */
    public function classifyShotZone(float $x, float $y): string
    {
        // Hoop center in HalfCourtChart viewBox (0 0 100 92) is (50, 12),
        // which corresponds to normalized Y = 12 / 0.92 ≈ 13.0435.
        $hoopX = 50.0;
        $hoopY = 12.0 / 0.92;
        $distanceFromHoop = hypot($x - $hoopX, $y - $hoopY);

        if ($distanceFromHoop <= 14.0) {
            return 'Restricted Area';
        }

        // Paint bounds: x in [34, 66], y in [0, 36 / 0.92 ≈ 39.13]
        $paintBottomY = 36.0 / 0.92;

        if ($x >= 34.0 && $x <= 66.0 && $y <= $paintBottomY) {
            return $x < 50.0 ? 'Left Paint' : 'Right Paint';
        }

        // 2-Point Arc: straight sidelines at x=8 and x=92 up to y=16/0.92 (17.3913),
        // then radius 42 around (50, 17.3913)
        $arcCornerY = 16.0 / 0.92;
        $isInsideArc = $y <= $arcCornerY
            ? ($x > 8.0 && $x < 92.0)
            : (hypot($x - 50.0, $y - $arcCornerY) < 42.0);

        if (! $isInsideArc) {
            return 'Beyond Arc';
        }

        if ($x < 36.0) {
            return 'Left Wing';
        }

        if ($x > 64.0) {
            return 'Right Wing';
        }

        return 'Top of Key';
    }

    /**
     * Calculate shot chart data, 7-zone breakdown, and summary metrics from active game events.
     *
     * @param  iterable<int, GameEvent>  $events
     * @return array{
     *     game_id: int,
     *     shots: list<array<string, mixed>>,
     *     zones: list<array<string, mixed>>,
     *     summary: array<string, mixed>
     * }
     */
    public function calculateShotChartAnalytics(
        Game $game,
        iterable $events,
        ?int $gameTeamId = null,
        ?int $gamePlayerId = null,
        ?int $gamePeriodId = null,
    ): array {
        $activeEvents = $this->filterActiveEvents($events);

        $teamsById = $game->gameTeams->keyBy('id');
        $playersById = $game->gameTeams
            ->flatMap(fn (GameTeam $team) => $team->gamePlayers)
            ->keyBy('id');

        $zoneBuckets = [];
        foreach (self::SHOT_ZONES as $zoneName) {
            $zoneBuckets[$zoneName] = [
                'zone' => $zoneName,
                'fga' => 0,
                'fgm' => 0,
                'fg_pct' => 0.0,
                'points' => 0,
                'points_per_fga' => 0.0,
            ];
        }

        $shots = [];
        $unlocatedCount = 0;
        $madeLocated = 0;
        $missedLocated = 0;
        $totalLocatedPoints = 0;

        foreach ($activeEvents as $event) {
            if (
                $event->event_role !== EventRole::Primary
                || ! in_array($event->event_type, [EventType::Made, EventType::Missed], true)
                || in_array($event->event_subtype, self::FREE_THROW_SUBTYPES, true)
            ) {
                continue;
            }

            if ($gameTeamId !== null && $event->game_team_id !== $gameTeamId) {
                continue;
            }

            if ($gamePlayerId !== null && $event->game_player_id !== $gamePlayerId) {
                continue;
            }

            if ($gamePeriodId !== null && $event->gamePlay?->game_period_id !== $gamePeriodId) {
                continue;
            }

            if ($event->court_x === null || $event->court_y === null) {
                $unlocatedCount++;

                continue;
            }

            $x = round((float) $event->court_x, 1);
            $y = round((float) $event->court_y, 1);
            $zone = $this->classifyShotZone($x, $y);
            $isMade = $event->event_type === EventType::Made;
            $pointsAwarded = $isMade ? (int) $event->points_awarded : 0;

            $zoneBuckets[$zone]['fga']++;
            if ($isMade) {
                $zoneBuckets[$zone]['fgm']++;
                $zoneBuckets[$zone]['points'] += $pointsAwarded;
                $madeLocated++;
                $totalLocatedPoints += $pointsAwarded;
            } else {
                $missedLocated++;
            }

            /** @var GameTeam|null $team */
            $team = $event->game_team_id !== null ? $teamsById->get($event->game_team_id) : null;
            /** @var GamePlayer|null $player */
            $player = $event->game_player_id !== null ? $playersById->get($event->game_player_id) : null;
            $play = $event->gamePlay;

            $shots[] = [
                'id' => $event->id,
                'play_id' => $event->play_id,
                'game_team_id' => $event->game_team_id,
                'side' => $team?->side,
                'team_name' => $team?->team_name_snapshot ?? 'Team',
                'game_player_id' => $event->game_player_id,
                'player_name' => $player?->player_name_snapshot ?? 'Player',
                'jersey_number' => $player?->jersey_number_snapshot,
                'game_period_id' => $play?->game_period_id,
                'period_number' => $play?->gamePeriod?->period_number ?? $game->current_period_number,
                'period_type' => $play?->gamePeriod?->period_type->value ?? 'REGULATION',
                'result' => $isMade ? 'MADE' : 'MISSED',
                'made' => $isMade,
                'shot_value' => $event->shot_value ?? 1,
                'points_awarded' => $pointsAwarded,
                'court_x' => $x,
                'court_y' => $y,
                'zone' => $zone,
            ];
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

            $fgPct = $this->calculatePercentage($fgm, $fga);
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
            'game_id' => $game->id,
            'shots' => $shots,
            'zones' => $zones,
            'summary' => [
                'total_located_shots' => $totalLocated,
                'made_located_shots' => $madeLocated,
                'missed_located_shots' => $missedLocated,
                'overall_fg_pct' => $this->calculatePercentage($madeLocated, $totalLocated),
                'total_located_points' => $totalLocatedPoints,
                'unlocated_shots_count' => $unlocatedCount,
                'most_attempted_zone' => $mostAttemptedZone,
                'highest_fg_pct_zone' => $highestFgZone,
            ],
        ];
    }

    /**
     * Calculate match comparison metrics (Scoring Breakdown & Game Performance) from active plays and events.
     *
     * @param  iterable<int, GamePlay>  $plays
     * @param  iterable<int, GameEvent>  $events
     * @return array<string, mixed>
     */
    public function calculateMatchComparison(Game $game, iterable $plays, iterable $events): array
    {
        $teamA = $game->gameTeams->firstWhere('side', 'A');
        $teamB = $game->gameTeams->firstWhere('side', 'B');

        if ($teamA === null || $teamB === null) {
            return [
                'scoring_breakdown' => [],
                'game_performance' => [],
            ];
        }

        $activePlays = ($plays instanceof Collection ? $plays : collect($plays))
            ->filter(fn (GamePlay $p): bool => $p->voided_at === null)
            ->sortBy([['sequence_number', 'asc'], ['id', 'asc']])
            ->values();

        $activeEvents = $this->filterActiveEvents($events);
        $eventsByPlayId = $activeEvents->groupBy('play_id');
        $playersById = $game->gameTeams
            ->flatMap(fn (GameTeam $t) => $t->gamePlayers)
            ->keyBy('id');

        $paintZones = ['Restricted Area', 'Left Paint', 'Right Paint'];
        $paintPts = ['A' => 0, 'B' => 0];
        $benchPts = ['A' => 0, 'B' => 0];
        $ptsFromTurnovers = ['A' => 0, 'B' => 0];
        $secondChancePts = ['A' => 0, 'B' => 0];

        foreach ($activeEvents as $event) {
            $side = $event->game_team_id === $teamA->id ? 'A' : ($event->game_team_id === $teamB->id ? 'B' : null);
            if ($side === null || $event->points_awarded <= 0) {
                continue;
            }

            /** @var GamePlayer|null $player */
            $player = $event->game_player_id !== null ? $playersById->get($event->game_player_id) : null;
            if ($player !== null && ! $player->is_starter) {
                $benchPts[$side] += (int) $event->points_awarded;
            }

            if (
                $event->event_role === EventRole::Primary
                && $event->event_type === EventType::Made
                && ! in_array($event->event_subtype, self::FREE_THROW_SUBTYPES, true)
                && $event->court_x !== null
                && $event->court_y !== null
            ) {
                $zone = $this->classifyShotZone((float) $event->court_x, (float) $event->court_y);
                if (in_array($zone, $paintZones, true)) {
                    $paintPts[$side] += (int) $event->points_awarded;
                }
            }
        }

        $biggestLead = ['A' => 0, 'B' => 0];
        $biggestRun = ['A' => 0, 'B' => 0];
        $currentRunSide = null;
        $currentRunPoints = 0;
        $leadChanges = 0;
        $timesTied = 0;
        $previousLeader = null;
        $pendingTurnoverBeneficiarySide = null;
        $pendingOrebSide = null;

        foreach ($activePlays as $play) {
            $playEvents = $eventsByPlayId->get($play->id, collect());
            $playScoreA = (int) $play->score_team_a_after - (int) $play->score_team_a_before;
            $playScoreB = (int) $play->score_team_b_after - (int) $play->score_team_b_before;

            if ($playScoreA > 0) {
                if ($pendingTurnoverBeneficiarySide === 'A') {
                    $ptsFromTurnovers['A'] += $playScoreA;
                }
                if ($pendingOrebSide === 'A') {
                    $secondChancePts['A'] += $playScoreA;
                }
                $currentRunPoints = $currentRunSide === 'A' ? $currentRunPoints + $playScoreA : $playScoreA;
                $currentRunSide = 'A';
                $biggestRun['A'] = max($biggestRun['A'], $currentRunPoints);
                $pendingTurnoverBeneficiarySide = null;
                $pendingOrebSide = null;
            } elseif ($playScoreB > 0) {
                if ($pendingTurnoverBeneficiarySide === 'B') {
                    $ptsFromTurnovers['B'] += $playScoreB;
                }
                if ($pendingOrebSide === 'B') {
                    $secondChancePts['B'] += $playScoreB;
                }
                $currentRunPoints = $currentRunSide === 'B' ? $currentRunPoints + $playScoreB : $playScoreB;
                $currentRunSide = 'B';
                $biggestRun['B'] = max($biggestRun['B'], $currentRunPoints);
                $pendingTurnoverBeneficiarySide = null;
                $pendingOrebSide = null;
            }

            foreach ($playEvents as $ev) {
                if ($ev->event_role === EventRole::Primary && $ev->event_type === EventType::Turnover) {
                    $pendingTurnoverBeneficiarySide = $ev->game_team_id === $teamA->id ? 'B' : 'A';
                    $pendingOrebSide = null;
                } elseif ($ev->event_role === EventRole::Rebound) {
                    $isOreb = strtolower(trim((string) $ev->event_subtype)) === 'offensive rebound';
                    if ($isOreb) {
                        $pendingOrebSide = $ev->game_team_id === $teamA->id ? 'A' : ($ev->game_team_id === $teamB->id ? 'B' : null);
                    } else {
                        $pendingOrebSide = null;
                        $pendingTurnoverBeneficiarySide = null;
                    }
                }
            }

            $diff = (int) $play->score_team_a_after - (int) $play->score_team_b_after;
            if ($diff > 0) {
                $biggestLead['A'] = max($biggestLead['A'], $diff);
                if ($previousLeader === 'B') {
                    $leadChanges++;
                }
                $previousLeader = 'A';
            } elseif ($diff < 0) {
                $biggestLead['B'] = max($biggestLead['B'], abs($diff));
                if ($previousLeader === 'A') {
                    $leadChanges++;
                }
                $previousLeader = 'B';
            } elseif (((int) $play->score_team_a_after > 0 || (int) $play->score_team_b_after > 0) && ($playScoreA > 0 || $playScoreB > 0)) {
                $timesTied++;
            }
        }

        return [
            'scoring_breakdown' => [
                ['label' => 'Points in the Paint', 'team_a' => $paintPts['A'], 'team_b' => $paintPts['B']],
                ['label' => 'Points from Turnovers', 'team_a' => $ptsFromTurnovers['A'], 'team_b' => $ptsFromTurnovers['B']],
                ['label' => 'Second Chance Points', 'team_a' => $secondChancePts['A'], 'team_b' => $secondChancePts['B']],
                ['label' => 'Bench Points', 'team_a' => $benchPts['A'], 'team_b' => $benchPts['B']],
            ],
            'game_performance' => [
                ['label' => 'Biggest Lead', 'team_a' => $biggestLead['A'], 'team_b' => $biggestLead['B']],
                ['label' => 'Biggest Scoring Run', 'team_a' => $biggestRun['A'], 'team_b' => $biggestRun['B']],
                ['label' => 'Lead Changes', 'value' => $leadChanges],
                ['label' => 'Times Tied', 'value' => $timesTied],
            ],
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
