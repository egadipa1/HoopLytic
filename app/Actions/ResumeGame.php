<?php

namespace App\Actions;

use App\Actions\Concerns\ManagesGameLifecycle;
use App\Enums\GameStatus;
use App\Enums\PeriodStatus;
use App\Models\Game;
use App\Services\GameClockService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ResumeGame
{
    use ManagesGameLifecycle;

    public function __construct(public GameClockService $clockService) {}

    /**
     * Resume a PAUSED game back to LIVE status.
     */
    public function execute(Game $game, ?int $actorUserId = null, bool $startClock = true): Game
    {
        return DB::transaction(function () use ($game, $actorUserId, $startClock): Game {
            $lockedGame = Game::query()
                ->whereKey($game->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->ensureGameAuthorized($lockedGame, $actorUserId);

            if ($lockedGame->status !== GameStatus::Paused) {
                throw ValidationException::withMessages([
                    'status' => 'Only a PAUSED game can be resumed.',
                ]);
            }

            $hasLivePeriod = $lockedGame->gamePeriods()
                ->where('status', PeriodStatus::Live->value)
                ->exists();

            if (! $hasLivePeriod) {
                throw ValidationException::withMessages([
                    'period' => 'Cannot resume a game without an active LIVE period.',
                ]);
            }

            $lockedGame->status = GameStatus::Live;
            $lockedGame->save();

            if ($startClock) {
                $this->clockService->resume($lockedGame);
            }

            return $lockedGame->fresh(['gamePeriods']);
        });
    }
}
