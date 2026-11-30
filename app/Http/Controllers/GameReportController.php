<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesWorkspace;
use App\Models\Game;
use App\Models\GameOfficial;
use App\Models\GamePeriod;
use App\Models\GamePlayer;
use App\Models\GameTeam;
use App\Services\GameOutcomeService;
use App\Services\StatisticsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GameReportController extends Controller
{
    use ResolvesWorkspace;

    /**
     * Display the full post-game / live statistics report and shot chart analytics.
     */
    public function show(
        Request $request,
        string $currentTeam,
        Game $game,
        StatisticsService $statisticsService,
        GameOutcomeService $outcomeService,
    ): Response {
        $this->ensureInWorkspace($game, $this->resolveWorkspace($currentTeam));
        Gate::authorize('view', $game);

        $game->load([
            'tournament:id,name',
            'gameTeams' => fn ($query) => $query->orderBy('side'),
            'gameTeams.gamePlayers' => fn ($query) => $query
                ->orderByDesc('is_starter')
                ->orderBy('jersey_number_snapshot')
                ->orderBy('id'),
            'gameOfficials' => fn ($query) => $query->orderBy('id'),
            'gamePeriods' => fn ($query) => $query->orderBy('period_number'),
        ]);

        $teamIdFilter = $request->query('team_id') ? (int) $request->query('team_id') : null;
        $playerIdFilter = $request->query('player_id') ? (int) $request->query('player_id') : null;
        $periodIdFilter = $request->query('period_id') ? (int) $request->query('period_id') : null;

        $statistics = $statisticsService->getGameStatistics($game);
        $matchComparison = $statisticsService->getMatchComparison($game);
        $shotChart = $statisticsService->getShotChartAnalytics(
            game: $game,
            gameTeamId: $teamIdFilter,
            gamePlayerId: $playerIdFilter,
            gamePeriodId: $periodIdFilter,
        );
        $outcome = $outcomeService->evaluate($game);

        $teamsPayload = $game->gameTeams
            ->keyBy('side')
            ->map(fn (GameTeam $team): array => [
                'id' => $team->id,
                'side' => $team->side,
                'name' => $team->team_name_snapshot,
                'shortName' => $team->short_name_snapshot,
                'primaryColor' => $team->team_color_snapshot ?? ($team->side === 'A' ? '#2563eb' : '#dc2626'),
                'secondaryColor' => $team->secondary_color_snapshot,
                'coachName' => $team->coach_name_snapshot,
                'finalScore' => (int) $team->final_score,
                'players' => $team->gamePlayers->map(fn (GamePlayer $player): array => [
                    'id' => $player->id,
                    'gameTeamId' => $player->game_team_id,
                    'name' => $player->player_name_snapshot,
                    'jerseyNumber' => $player->jersey_number_snapshot,
                    'isCaptain' => $player->is_captain,
                    'isStarter' => $player->is_starter,
                ])->values()->all(),
            ]);

        return Inertia::render('games/Report', [
            'game' => [
                'id' => $game->id,
                'gameNumber' => $game->game_number,
                'competitionName' => $game->competition_name ?? $game->tournament?->name,
                'tournamentName' => $game->tournament?->name,
                'gameMode' => $game->game_mode->value,
                'status' => $game->status->value,
                'scheduledAt' => $game->scheduled_at?->toIso8601String(),
                'startedAt' => $game->started_at?->toIso8601String(),
                'finishedAt' => $game->finished_at?->toIso8601String(),
                'venue' => $game->venue,
                'city' => $game->city,
                'court' => $game->court,
                'periodsCount' => $game->periods_count,
                'isOvertime' => $game->is_overtime,
                'targetScore' => $game->target_score,
                'officials' => $game->gameOfficials->map(fn (GameOfficial $official): array => [
                    'id' => $official->id,
                    'name' => $official->name_snapshot,
                    'role' => $official->role,
                    'shirtNumber' => $official->shirt_number,
                ])->values()->all(),
            ],
            'teams' => [
                'A' => $teamsPayload->get('A'),
                'B' => $teamsPayload->get('B'),
            ],
            'periods' => $game->gamePeriods->map(fn (GamePeriod $period): array => [
                'id' => $period->id,
                'periodNumber' => $period->period_number,
                'periodType' => $period->period_type->value,
                'status' => $period->status->value,
            ])->values()->all(),
            'outcome' => $outcome,
            'statistics' => $statistics,
            'matchComparison' => $matchComparison,
            'shotChart' => $shotChart,
            'filters' => [
                'team_id' => $teamIdFilter,
                'player_id' => $playerIdFilter,
                'period_id' => $periodIdFilter,
            ],
        ]);
    }

    /**
     * Stream CSV export for team statistics, player box score, zone statistics, or shot data.
     */
    public function exportCsv(
        Request $request,
        string $currentTeam,
        Game $game,
        StatisticsService $statisticsService,
    ): StreamedResponse {
        $this->ensureInWorkspace($game, $this->resolveWorkspace($currentTeam));
        Gate::authorize('view', $game);

        $type = (string) $request->query('type', 'player-box-score');
        $allowedTypes = ['team-statistics', 'player-box-score', 'zone-statistics', 'shot-data'];

        if (! in_array($type, $allowedTypes, true)) {
            abort(422, 'Invalid export type.');
        }

        $teamIdFilter = $request->query('team_id') ? (int) $request->query('team_id') : null;
        $playerIdFilter = $request->query('player_id') ? (int) $request->query('player_id') : null;
        $periodIdFilter = $request->query('period_id') ? (int) $request->query('period_id') : null;

        $statistics = $statisticsService->getGameStatistics($game);
        $shotChart = $statisticsService->getShotChartAnalytics(
            game: $game,
            gameTeamId: $teamIdFilter,
            gamePlayerId: $playerIdFilter,
            gamePeriodId: $periodIdFilter,
        );

        $filename = "game-{$game->id}-{$type}.csv";

        return response()->streamDownload(function () use ($type, $statistics, $shotChart): void {
            $handle = fopen('php://output', 'w');

            if ($handle === false) {
                return;
            }

            // UTF-8 BOM for Excel compatibility
            fwrite($handle, "\xEF\xBB\xBF");

            if ($type === 'team-statistics') {
                fputcsv($handle, [
                    'Side',
                    'Team',
                    'PTS',
                    'FGM',
                    'FGA',
                    'FG%',
                    '1PM',
                    '1PA',
                    '1P%',
                    '2PM',
                    '2PA',
                    '2P%',
                    'FTM',
                    'FTA',
                    'FT%',
                    'OREB',
                    'DREB',
                    'REB',
                    'AST',
                    'STL',
                    'TO',
                    'PF',
                    'Team Fouls',
                ]);

                foreach ($statistics['teams'] as $team) {
                    $s = $team['stats'];
                    fputcsv($handle, [
                        $team['side'],
                        $team['team_name'],
                        $s['pts'],
                        $s['fgm'],
                        $s['fga'],
                        number_format((float) $s['fg_pct'], 1).'%',
                        $s['one_pm'],
                        $s['one_pa'],
                        number_format((float) $s['one_p_pct'], 1).'%',
                        $s['two_pm'],
                        $s['two_pa'],
                        number_format((float) $s['two_p_pct'], 1).'%',
                        $s['ftm'],
                        $s['fta'],
                        number_format((float) $s['ft_pct'], 1).'%',
                        $s['oreb'],
                        $s['dreb'],
                        $s['reb'],
                        $s['ast'],
                        $s['stl'],
                        $s['to'],
                        $s['pf'],
                        $s['team_fouls'] ?? 0,
                    ]);
                }
            } elseif ($type === 'player-box-score') {
                fputcsv($handle, [
                    'Side',
                    'Team',
                    'Jersey',
                    'Player',
                    'Starter',
                    'Captain',
                    'PTS',
                    'FGM',
                    'FGA',
                    'FG%',
                    '1PM',
                    '1PA',
                    '1P%',
                    '2PM',
                    '2PA',
                    '2P%',
                    'FTM',
                    'FTA',
                    'FT%',
                    'OREB',
                    'DREB',
                    'REB',
                    'AST',
                    'STL',
                    'TO',
                    'PF',
                ]);

                foreach (['A', 'B'] as $side) {
                    $teamName = $statistics['teams'][$side]['team_name'] ?? "Team {$side}";

                    foreach ($statistics['players'][$side] ?? [] as $player) {
                        $s = $player['stats'];
                        fputcsv($handle, [
                            $side,
                            $teamName,
                            $player['jersey_number'] ?? '',
                            $player['player_name'],
                            $player['is_starter'] ? 'Yes' : 'No',
                            $player['is_captain'] ? 'Yes' : 'No',
                            $s['pts'],
                            $s['fgm'],
                            $s['fga'],
                            number_format((float) $s['fg_pct'], 1).'%',
                            $s['one_pm'],
                            $s['one_pa'],
                            number_format((float) $s['one_p_pct'], 1).'%',
                            $s['two_pm'],
                            $s['two_pa'],
                            number_format((float) $s['two_p_pct'], 1).'%',
                            $s['ftm'],
                            $s['fta'],
                            number_format((float) $s['ft_pct'], 1).'%',
                            $s['oreb'],
                            $s['dreb'],
                            $s['reb'],
                            $s['ast'],
                            $s['stl'],
                            $s['to'],
                            $s['pf'],
                        ]);
                    }
                }
            } elseif ($type === 'zone-statistics') {
                fputcsv($handle, [
                    'Zone',
                    'FGA',
                    'FGM',
                    'FGM%',
                    'Points',
                    'Points/FGA',
                ]);

                foreach ($shotChart['zones'] as $zone) {
                    fputcsv($handle, [
                        $zone['zone'],
                        $zone['fga'],
                        $zone['fgm'],
                        number_format((float) $zone['fg_pct'], 1).'%',
                        $zone['points'],
                        number_format((float) $zone['points_per_fga'], 2),
                    ]);
                }
            } elseif ($type === 'shot-data') {
                fputcsv($handle, [
                    'Team',
                    'Player',
                    'Jersey Number',
                    'Period',
                    'Shot Result',
                    'Shot Value',
                    'Points Awarded',
                    'X Coordinate',
                    'Y Coordinate',
                    'Zone',
                ]);

                foreach ($shotChart['shots'] as $shot) {
                    $periodLabel = $shot['period_type'] === 'OVERTIME'
                        ? 'OT'.max(1, (int) $shot['period_number'] - 1)
                        : 'P'.$shot['period_number'];

                    fputcsv($handle, [
                        $shot['team_name'],
                        $shot['player_name'],
                        $shot['jersey_number'] ?? '',
                        $periodLabel,
                        $shot['result'],
                        $shot['shot_value'],
                        $shot['points_awarded'],
                        $shot['court_x'],
                        $shot['court_y'],
                        $shot['zone'],
                    ]);
                }
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Display the dedicated Shot Zone Performance Report (single-game or multi-game aggregation).
     */
    public function shotZoneReport(
        Request $request,
        string $currentTeam,
        StatisticsService $statisticsService,
    ): Response {
        $workspace = $this->resolveWorkspace($currentTeam);

        $workspaceGames = Game::query()
            ->forWorkspace($workspace->id)
            ->with(['gameTeams' => fn ($q) => $q->orderBy('side')])
            ->orderByDesc('id')
            ->get();

        $requestedIds = $request->query('game_ids');
        $selectedGameIds = is_array($requestedIds)
            ? array_values(array_filter(array_map('intval', $requestedIds)))
            : [];

        if ($selectedGameIds === [] && $request->query('game_id')) {
            $selectedGameIds = [(int) $request->query('game_id')];
        }

        if ($selectedGameIds === [] && $workspaceGames->isNotEmpty()) {
            $selectedGameIds = [$workspaceGames->first()->id];
        }

        $selectedGames = $workspaceGames->whereIn('id', $selectedGameIds)->values();
        $shotChart = $statisticsService->getMultiGameShotChartAnalytics(
            $selectedGames->pluck('id')->all(),
            $workspace->id,
        );

        return Inertia::render('games/ShotZoneReport', [
            'games' => $workspaceGames->map(function (Game $g): array {
                $teamA = $g->gameTeams->firstWhere('side', 'A');
                $teamB = $g->gameTeams->firstWhere('side', 'B');

                return [
                    'id' => $g->id,
                    'competitionName' => $g->competition_name ?? ($g->game_mode->value === 'TOURNAMENT' ? 'Tournament Match' : 'Regular Match'),
                    'status' => $g->status->value,
                    'teamAName' => $teamA?->team_name_snapshot ?? 'Team A',
                    'teamBName' => $teamB?->team_name_snapshot ?? 'Team B',
                    'scoreA' => (int) ($teamA?->final_score ?? 0),
                    'scoreB' => (int) ($teamB?->final_score ?? 0),
                ];
            })->values()->all(),
            'selectedGameIds' => $selectedGames->pluck('id')->all(),
            'shotChart' => $shotChart,
        ]);
    }
}
