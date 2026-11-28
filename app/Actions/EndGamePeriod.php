<?php

namespace App\Actions;

use App\Actions\Concerns\ManagesGameLifecycle;
use App\Enums\GameStatus;
use App\Enums\PeriodStatus;
use App\Models\Game;
use App\Models\GamePeriod;
use App\Services\GameClockService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EndGamePeriod
{
    use ManagesGameLifecycle;

    public function __construct(public GameClockService $clockService) {}

    /**
     * End the active LIVE period, stop the clock, and pause the game.
     */
    public function execute(Game $game, ?GamePeriod $period = null, ?int $actorUserId = null): GamePeriod
    {
        return DB::transaction(function () use ($game, $period, $actorUserId): GamePeriod {
            $lockedGame = Game::query()
                ->whereKey($game->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->ensureGameAuthorized($lockedGame, $actorUserId);

            if (! in_array($lockedGame->status, [GameStatus::Live, GameStatus::Paused], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Periods can only be ended when the game is LIVE or PAUSED.',
                ]);
            }

            $targetPeriodQuery = GamePeriod::query()
                ->where('game_id', $lockedGame->id)
                ->lockForUpdate();

            if ($period !== null) {
                if ($period->game_id !== $lockedGame->id) {
                    throw ValidationException::withMessages([
                        'period' => 'The selected period does not belong to this game.',
                    ]);
                }

                $targetPeriod = $targetPeriodQuery->whereKey($period->id)->firstOrFail();
            } else {
                $targetPeriod = $targetPeriodQuery
                    ->where('status', PeriodStatus::Live->value)
                    ->orderByDesc('period_number')
                    ->first();
            }

            if ($targetPeriod === null || $targetPeriod->status !== PeriodStatus::Live) {
                throw ValidationException::withMessages([
                    'period' => 'There is no active LIVE period to end.',
                ]);
            }

            $now = now();

            $this->clockService->stop($lockedGame, $now);

            $targetPeriod->status = PeriodStatus::Ended;
            $targetPeriod->ended_at = $now;
            $targetPeriod->save();

            if ($lockedGame->status === GameStatus::Live) {
                $lockedGame->status = GameStatus::Paused;
                $lockedGame->save();
            }

            return $targetPeriod->fresh();
        });
    }
}
