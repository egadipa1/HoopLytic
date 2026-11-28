<?php

namespace App\Actions;

use App\Actions\Concerns\ManagesGameLifecycle;
use App\Enums\GameStatus;
use App\Models\Game;
use App\Services\GameClockService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PauseGame
{
    use ManagesGameLifecycle;

    public function __construct(public GameClockService $clockService) {}

    /**
     * Pause a LIVE game and freeze the game clock.
     */
    public function execute(Game $game, ?int $actorUserId = null): Game
    {
        return DB::transaction(function () use ($game, $actorUserId): Game {
            $lockedGame = Game::query()
                ->whereKey($game->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->ensureGameAuthorized($lockedGame, $actorUserId);

            if ($lockedGame->status !== GameStatus::Live) {
                throw ValidationException::withMessages([
                    'status' => 'Only a LIVE game can be paused.',
                ]);
            }

            $this->clockService->pause($lockedGame);

            $lockedGame->status = GameStatus::Paused;
            $lockedGame->save();

            return $lockedGame->fresh(['gamePeriods']);
        });
    }
}
