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
use App\Services\PossessionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StartGame
{
    use ManagesGameLifecycle;

    public function __construct(
        public GameClockService $clockService,
        public PossessionService $possessionService,
    ) {}

    /**
     * Transition a READY game to LIVE, start its first period, and set optional initial possession.
     */
    public function execute(
        Game $game,
        ?GameTeam $initialPossessionTeam = null,
        ?int $actorUserId = null,
        bool $startClock = true,
    ): Game {
        return DB::transaction(function () use ($game, $initialPossessionTeam, $actorUserId, $startClock): Game {
            $lockedGame = Game::query()
                ->whereKey($game->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->ensureGameAuthorized($lockedGame, $actorUserId);

            if ($lockedGame->status !== GameStatus::Ready) {
                throw ValidationException::withMessages([
                    'status' => 'Only a READY game can be started.',
                ]);
            }

            $this->ensureNoLivePeriod($lockedGame);

            $period = GamePeriod::query()
                ->where('game_id', $lockedGame->id)
                ->where('period_number', 1)
                ->lockForUpdate()
                ->first();

            if ($period === null) {
                $period = GamePeriod::create([
                    'game_id' => $lockedGame->id,
                    'period_number' => 1,
                    'period_type' => PeriodType::Regulation,
                    'duration_seconds' => $lockedGame->period_duration_seconds,
                    'status' => PeriodStatus::Pending,
                ]);
            } elseif ($period->status !== PeriodStatus::Pending) {
                throw ValidationException::withMessages([
                    'period' => 'The opening period is not in PENDING status.',
                ]);
            }

            $now = now();

            $period->status = PeriodStatus::Live;
            $period->started_at = $period->started_at ?? $now;
            $period->save();

            $lockedGame->status = GameStatus::Live;
            $lockedGame->current_period_number = $period->period_number;
            $lockedGame->started_at = $lockedGame->started_at ?? $now;
            $lockedGame->clock_remaining_seconds = $period->duration_seconds;
            $lockedGame->clock_running = false;
            $lockedGame->clock_updated_at = $now;
            $lockedGame->save();

            if ($initialPossessionTeam !== null) {
                $this->possessionService->setInitialPossession(
                    game: $lockedGame,
                    toTeam: $initialPossessionTeam,
                    actorUserId: $actorUserId ?? $lockedGame->created_by,
                    reason: 'Initial game possession',
                    period: $period,
                    clockSeconds: $lockedGame->clock_remaining_seconds,
                );
            }

            if ($startClock) {
                $this->clockService->start($lockedGame, $now);
            }

            return $lockedGame->fresh(['gamePeriods', 'gameTeams', 'possessionGameTeam']);
        });
    }
}
