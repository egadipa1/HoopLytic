<?php

namespace App\Actions;

use App\Actions\Concerns\ManagesGameLifecycle;
use App\Enums\GameStatus;
use App\Enums\PeriodStatus;
use App\Enums\PeriodType;
use App\Models\Game;
use App\Models\GamePeriod;
use App\Models\GameTeam;
use App\Services\GameClockService;
use App\Services\GameOutcomeService;
use App\Services\PossessionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StartNextPeriod
{
    use ManagesGameLifecycle;

    public function __construct(
        public GameClockService $clockService,
        public GameOutcomeService $outcomeService,
        public PossessionService $possessionService,
    ) {}

    /**
     * Start the next period (regulation or overtime) and apply optional period-rule possession.
     */
    public function execute(
        Game $game,
        ?int $durationSeconds = null,
        ?GameTeam $possessionTeam = null,
        ?int $actorUserId = null,
        bool $startClock = true,
    ): GamePeriod {
        return DB::transaction(function () use ($game, $durationSeconds, $possessionTeam, $actorUserId, $startClock): GamePeriod {
            $lockedGame = Game::query()
                ->whereKey($game->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->ensureGameAuthorized($lockedGame, $actorUserId);

            if (! in_array($lockedGame->status, [GameStatus::Live, GameStatus::Paused], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Next period can only start when the game is LIVE or PAUSED.',
                ]);
            }

            $this->ensureNoLivePeriod($lockedGame);

            $lastPeriod = GamePeriod::query()
                ->where('game_id', $lockedGame->id)
                ->orderByDesc('period_number')
                ->lockForUpdate()
                ->first();

            if ($lastPeriod === null || $lastPeriod->status !== PeriodStatus::Ended) {
                throw ValidationException::withMessages([
                    'period' => 'The previous period must be ended before starting the next period.',
                ]);
            }

            $outcome = $this->outcomeService->evaluate($lockedGame);

            if ($outcome['can_finish']) {
                throw ValidationException::withMessages([
                    'period' => 'A winner has already been determined; finish the game instead of starting a new period.',
                ]);
            }

            $nextPeriodNumber = $lastPeriod->period_number + 1;
            $isRegulationContinuation = ! $lockedGame->is_overtime && $nextPeriodNumber <= $lockedGame->periods_count;
            $periodType = $isRegulationContinuation ? PeriodType::Regulation : PeriodType::Overtime;

            $resolvedDuration = $durationSeconds !== null
                ? max(0, $durationSeconds)
                : ($periodType === PeriodType::Regulation ? $lockedGame->period_duration_seconds : 0);

            $now = now();

            $nextPeriod = GamePeriod::create([
                'game_id' => $lockedGame->id,
                'period_number' => $nextPeriodNumber,
                'period_type' => $periodType,
                'duration_seconds' => $resolvedDuration,
                'started_at' => $now,
                'status' => PeriodStatus::Live,
            ]);

            $lockedGame->current_period_number = $nextPeriodNumber;
            $lockedGame->periods_count = max($lockedGame->periods_count, $nextPeriodNumber);
            $lockedGame->is_overtime = $periodType === PeriodType::Overtime || $lockedGame->is_overtime;
            $lockedGame->status = GameStatus::Live;
            $lockedGame->save();

            $this->clockService->resetForPeriod($lockedGame, $resolvedDuration, $now);

            if ($possessionTeam !== null) {
                $this->possessionService->applyPeriodRulePossession(
                    game: $lockedGame,
                    toTeam: $possessionTeam,
                    period: $nextPeriod,
                    actorUserId: $actorUserId ?? $lockedGame->created_by,
                    reason: 'Period transition possession',
                    clockSeconds: $resolvedDuration,
                );
            }

            if ($startClock && $resolvedDuration > 0) {
                $this->clockService->start($lockedGame, $now);
            }

            return $nextPeriod->fresh();
        });
    }
}
