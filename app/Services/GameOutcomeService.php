<?php

namespace App\Services;

use App\Enums\PeriodStatus;
use App\Enums\PeriodType;
use App\Models\Game;
use App\Models\GameEvent;
use Carbon\CarbonInterface;

class GameOutcomeService
{
    public function __construct(public GameClockService $clockService) {}

    /**
     * Evaluate current FIBA 3x3 win/overtime status without mutating the game.
     *
     * @return array{
     *     status: string,
     *     can_finish: bool,
     *     requires_overtime: bool,
     *     winner_game_team_id: int|null,
     *     winner_side: string|null,
     *     score_a: int,
     *     score_b: int
     * }
     */
    public function evaluate(Game $game, ?CarbonInterface $asOf = null): array
    {
        $teamA = $game->teamA()->first();
        $teamB = $game->teamB()->first();

        $scoreA = (int) ($teamA?->final_score ?? 0);
        $scoreB = (int) ($teamB?->final_score ?? 0);

        if ($game->is_overtime) {
            return $this->evaluateOvertime($game, $teamA?->id, $teamB?->id, $scoreA, $scoreB);
        }

        $targetScore = max(1, (int) $game->target_score);

        if (($scoreA >= $targetScore || $scoreB >= $targetScore) && $scoreA !== $scoreB) {
            return $this->buildWinnerResult('REGULATION_TARGET_REACHED', $teamA?->id, $teamB?->id, $scoreA, $scoreB);
        }

        $regulationEnded = $this->isCurrentPeriodEnded($game) || $this->clockService->isExpired($game, $asOf);

        if ($regulationEnded) {
            if ($scoreA !== $scoreB) {
                return $this->buildWinnerResult('REGULATION_WIN_BY_CLOCK', $teamA?->id, $teamB?->id, $scoreA, $scoreB);
            }

            return [
                'status' => 'OVERTIME_REQUIRED',
                'can_finish' => false,
                'requires_overtime' => true,
                'winner_game_team_id' => null,
                'winner_side' => null,
                'score_a' => $scoreA,
                'score_b' => $scoreB,
            ];
        }

        return [
            'status' => 'IN_PROGRESS',
            'can_finish' => false,
            'requires_overtime' => false,
            'winner_game_team_id' => null,
            'winner_side' => null,
            'score_a' => $scoreA,
            'score_b' => $scoreB,
        ];
    }

    /**
     * Evaluate overtime win condition (first team to score overtime_target_points or lead by target).
     *
     * @return array{
     *     status: string,
     *     can_finish: bool,
     *     requires_overtime: bool,
     *     winner_game_team_id: int|null,
     *     winner_side: string|null,
     *     score_a: int,
     *     score_b: int
     * }
     */
    private function evaluateOvertime(Game $game, ?int $teamAId, ?int $teamBId, int $scoreA, int $scoreB): array
    {
        $otTarget = max(1, (int) $game->overtime_target_points);

        $otPointsByTeam = GameEvent::query()
            ->active()
            ->whereHas('gamePlay', function ($query) use ($game): void {
                $query->where('game_id', $game->id)
                    ->active()
                    ->whereHas('gamePeriod', fn ($periodQuery) => $periodQuery->where('period_type', PeriodType::Overtime->value));
            })
            ->whereNotNull('game_team_id')
            ->selectRaw('game_team_id, COALESCE(SUM(points_awarded), 0) as ot_points')
            ->groupBy('game_team_id')
            ->pluck('ot_points', 'game_team_id');

        $otPointsA = $teamAId !== null ? (int) ($otPointsByTeam[$teamAId] ?? 0) : 0;
        $otPointsB = $teamBId !== null ? (int) ($otPointsByTeam[$teamBId] ?? 0) : 0;

        $leadReached = abs($scoreA - $scoreB) >= $otTarget;
        $targetPointsReached = ($otPointsA >= $otTarget || $otPointsB >= $otTarget) && $scoreA !== $scoreB;

        if ($leadReached || $targetPointsReached) {
            return $this->buildWinnerResult('OVERTIME_TARGET_REACHED', $teamAId, $teamBId, $scoreA, $scoreB);
        }

        return [
            'status' => 'IN_PROGRESS',
            'can_finish' => false,
            'requires_overtime' => false,
            'winner_game_team_id' => null,
            'winner_side' => null,
            'score_a' => $scoreA,
            'score_b' => $scoreB,
        ];
    }

    /**
     * Build a winning evaluation payload.
     *
     * @return array{
     *     status: string,
     *     can_finish: bool,
     *     requires_overtime: bool,
     *     winner_game_team_id: int|null,
     *     winner_side: string|null,
     *     score_a: int,
     *     score_b: int
     * }
     */
    private function buildWinnerResult(string $status, ?int $teamAId, ?int $teamBId, int $scoreA, int $scoreB): array
    {
        $teamAWins = $scoreA > $scoreB;

        return [
            'status' => $status,
            'can_finish' => true,
            'requires_overtime' => false,
            'winner_game_team_id' => $teamAWins ? $teamAId : $teamBId,
            'winner_side' => $teamAWins ? 'A' : 'B',
            'score_a' => $scoreA,
            'score_b' => $scoreB,
        ];
    }

    /**
     * Check whether the current period has already been marked ENDED.
     */
    private function isCurrentPeriodEnded(Game $game): bool
    {
        return $game->gamePeriods()
            ->where('period_number', $game->current_period_number)
            ->where('status', PeriodStatus::Ended->value)
            ->exists();
    }
}
