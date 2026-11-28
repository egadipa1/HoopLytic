<?php

namespace App\Actions;

use App\Actions\Concerns\HandlesGamePlayPayload;
use App\Actions\Concerns\ManagesGameLifecycle;
use App\Enums\GameStatus;
use App\Enums\PeriodStatus;
use App\Models\Game;
use App\Models\GamePeriod;
use App\Services\GameClockService;
use App\Services\GameOutcomeService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EndGame
{
    use HandlesGamePlayPayload;
    use ManagesGameLifecycle;

    public function __construct(
        public GameClockService $clockService,
        public GameOutcomeService $outcomeService,
    ) {}

    /**
     * Finish a game, close any active period, stop the clock, and finalize team scores.
     */
    public function execute(
        Game $game,
        ?int $actorUserId = null,
        bool $operatorConfirmed = false,
    ): Game {
        return DB::transaction(function () use ($game, $actorUserId, $operatorConfirmed): Game {
            $lockedGame = Game::query()
                ->whereKey($game->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->ensureGameAuthorized($lockedGame, $actorUserId);

            if (! in_array($lockedGame->status, [GameStatus::Live, GameStatus::Paused], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Only a LIVE or PAUSED game can be finished.',
                ]);
            }

            $this->recalculateGameTeamScores($lockedGame);
            $outcome = $this->outcomeService->evaluate($lockedGame);

            if (! $outcome['can_finish'] && ! $operatorConfirmed) {
                throw ValidationException::withMessages([
                    'game' => 'The game has not met a valid FIBA 3x3 win condition and requires explicit operator confirmation.',
                ]);
            }

            $now = now();

            $this->clockService->stop($lockedGame, $now);

            GamePeriod::query()
                ->where('game_id', $lockedGame->id)
                ->where('status', PeriodStatus::Live->value)
                ->update([
                    'status' => PeriodStatus::Ended->value,
                    'ended_at' => $now,
                ]);

            $lockedGame->status = GameStatus::Finished;
            $lockedGame->finished_at = $now;
            $lockedGame->save();

            return $lockedGame->fresh(['gameTeams', 'gamePeriods']);
        });
    }
}
