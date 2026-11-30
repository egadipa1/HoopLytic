<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesWorkspace;
use App\Models\Game;
use App\Models\GameEvent;
use App\Models\GamePeriod;
use App\Models\GamePlay;
use App\Models\GamePlayer;
use App\Models\GameTeam;
use App\Services\GameClockService;
use App\Services\GameOutcomeService;
use App\Services\PossessionService;
use App\Services\StatisticsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LiveGameController extends Controller
{
    use ResolvesWorkspace;

    /**
     * Render the Live Game console with authoritative backend state.
     */
    public function show(
        Request $request,
        string $currentTeam,
        Game $game,
        GameClockService $clockService,
        GameOutcomeService $outcomeService,
        StatisticsService $statisticsService,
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
            'gamePeriods' => fn ($query) => $query->orderBy('period_number'),
            'possessionGameTeam:id,side,team_name_snapshot,short_name_snapshot,team_color_snapshot',
        ]);

        $plays = $game->gamePlays()
            ->with([
                'gamePeriod:id,period_number,period_type',
                'gameEvents' => fn ($query) => $query->orderBy('sequence_number')->orderBy('id'),
            ])
            ->orderByDesc('sequence_number')
            ->orderByDesc('id')
            ->get();

        $now = now();
        $remainingSeconds = $clockService->getRemainingSeconds($game, $now);
        $outcome = $outcomeService->evaluate($game, $now);
        $statistics = $statisticsService->getGameStatistics($game);

        $shotTeamId = $request->query('shot_team_id') ? (int) $request->query('shot_team_id') : null;
        $shotPlayerId = $request->query('shot_player_id') ? (int) $request->query('shot_player_id') : null;
        $shotPeriodId = $request->query('shot_period_id') ? (int) $request->query('shot_period_id') : null;

        $shotChart = $statisticsService->getShotChartAnalytics(
            game: $game,
            gameTeamId: $shotTeamId,
            gamePlayerId: $shotPlayerId,
            gamePeriodId: $shotPeriodId,
        );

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
                    'position' => $player->position,
                    'isCaptain' => $player->is_captain,
                    'isStarter' => $player->is_starter,
                ])->values()->all(),
            ]);

        $periodsPayload = $game->gamePeriods->map(fn (GamePeriod $period): array => [
            'id' => $period->id,
            'periodNumber' => $period->period_number,
            'periodType' => $period->period_type->value,
            'durationSeconds' => $period->duration_seconds,
            'status' => $period->status->value,
            'startedAt' => $period->started_at?->toIso8601String(),
            'endedAt' => $period->ended_at?->toIso8601String(),
        ])->values()->all();

        $playsPayload = $plays->map(fn (GamePlay $play): array => [
            'id' => $play->id,
            'gamePeriodId' => $play->game_period_id,
            'periodNumber' => $play->gamePeriod?->period_number ?? $game->current_period_number,
            'periodType' => $play->gamePeriod?->period_type->value ?? 'REGULATION',
            'sequenceNumber' => $play->sequence_number,
            'clockSeconds' => $play->clock_seconds,
            'scoreTeamABefore' => $play->score_team_a_before,
            'scoreTeamBBefore' => $play->score_team_b_before,
            'scoreTeamAAfter' => $play->score_team_a_after,
            'scoreTeamBAfter' => $play->score_team_b_after,
            'possessionBeforeGameTeamId' => $play->possession_before_game_team_id,
            'possessionAfterGameTeamId' => $play->possession_after_game_team_id,
            'createdAt' => $play->created_at?->toIso8601String(),
            'voidedAt' => $play->voided_at?->toIso8601String(),
            'correctionReason' => $play->correction_reason,
            'events' => $play->gameEvents->map(fn (GameEvent $event): array => [
                'id' => $event->id,
                'gameTeamId' => $event->game_team_id,
                'gamePlayerId' => $event->game_player_id,
                'relatedGamePlayerId' => $event->related_game_player_id,
                'eventRole' => $event->event_role->value,
                'eventType' => $event->event_type?->value,
                'eventSubtype' => $event->event_subtype,
                'shotValue' => $event->shot_value,
                'pointsAwarded' => $event->points_awarded,
                'result' => $event->result,
                'courtX' => $event->court_x,
                'courtY' => $event->court_y,
                'sequenceNumber' => $event->sequence_number,
                'createdAt' => $event->created_at?->toIso8601String(),
                'voidedAt' => $event->voided_at?->toIso8601String(),
                'correctionReason' => $event->correction_reason,
            ])->values()->all(),
        ])->values()->all();

        $activePeriod = $game->gamePeriods->firstWhere('period_number', $game->current_period_number);

        return Inertia::render('games/Live', [
            'game' => [
                'id' => $game->id,
                'gameNumber' => $game->game_number,
                'competitionName' => $game->competition_name ?? $game->tournament?->name,
                'venue' => $game->venue,
                'court' => $game->court,
                'gameMode' => $game->game_mode->value,
                'status' => $game->status->value,
                'periodsCount' => $game->periods_count,
                'periodDurationSeconds' => $game->period_duration_seconds,
                'targetScore' => $game->target_score,
                'overtimeTargetPoints' => $game->overtime_target_points,
                'isOvertime' => $game->is_overtime,
                'currentPeriodNumber' => $game->current_period_number,
                'currentPeriodId' => $activePeriod?->id,
                'clockRemainingSeconds' => $remainingSeconds,
                'clockRunning' => $game->clock_running,
                'clockUpdatedAt' => $game->clock_updated_at?->toIso8601String(),
                'serverNow' => $now->toIso8601String(),
                'possessionGameTeamId' => $game->possession_game_team_id,
                'startedAt' => $game->started_at?->toIso8601String(),
                'finishedAt' => $game->finished_at?->toIso8601String(),
            ],
            'teams' => [
                'A' => $teamsPayload->get('A'),
                'B' => $teamsPayload->get('B'),
            ],
            'periods' => $periodsPayload,
            'plays' => $playsPayload,
            'outcome' => $outcome,
            'statistics' => $statistics,
            'shotChart' => $shotChart,
            'realtime' => [
                'reverbConfigured' => false,
                'pollIntervalMs' => 5000,
            ],
        ]);
    }

    /**
     * Manually set the team currently in possession via PossessionService.
     */
    public function setPossession(
        Request $request,
        string $currentTeam,
        Game $game,
        PossessionService $possessionService,
        GameClockService $clockService,
    ): RedirectResponse {
        $this->ensureInWorkspace($game, $this->resolveWorkspace($currentTeam));
        Gate::authorize('update', $game);

        $validated = $request->validate([
            'game_team_id' => ['required', 'integer'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $targetTeam = $game->gameTeams()
            ->whereKey((int) $validated['game_team_id'])
            ->first();

        if ($targetTeam === null) {
            throw ValidationException::withMessages([
                'game_team_id' => 'The selected team does not belong to this game.',
            ]);
        }

        $activePeriod = $game->currentPeriod()->first();
        $clockSeconds = $clockService->getRemainingSeconds($game);

        $possessionService->setManualPossession(
            game: $game,
            toTeam: $targetTeam,
            actorUserId: $request->user()->id,
            reason: $validated['reason'] ?? 'Manual possession change by operator',
            period: $activePeriod,
            clockSeconds: $clockSeconds,
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Possession updated to :team.', ['team' => $targetTeam->team_name_snapshot]),
        ]);

        return back();
    }
}
