<?php

namespace App\Actions;

use App\Actions\Concerns\HandlesGamePlayPayload;
use App\Models\Game;
use App\Models\GamePlay;
use App\Services\PossessionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VoidGamePlay
{
    use HandlesGamePlayPayload;

    public function __construct(public PossessionService $possessionService) {}

    /**
     * Soft-void a GamePlay and all its GameEvents, recalculating scores and possession.
     */
    public function execute(Game $game, GamePlay $play, ?string $reason = null): GamePlay
    {
        return DB::transaction(function () use ($game, $play, $reason): GamePlay {
            $lockedGame = Game::query()
                ->whereKey($game->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedPlay = GamePlay::query()
                ->whereKey($play->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedPlay->game_id !== $lockedGame->id) {
                throw ValidationException::withMessages([
                    'play' => 'The selected play does not belong to this game.',
                ]);
            }

            if ($lockedPlay->isVoided()) {
                throw ValidationException::withMessages([
                    'play' => 'This play has already been voided.',
                ]);
            }

            $this->ensureGameIsRecordable($lockedGame);

            $voidedAt = now();

            $lockedPlay->voided_at = $voidedAt;
            $lockedPlay->correction_reason = $reason;
            $lockedPlay->save();

            $lockedPlay->gameEvents()
                ->whereNull('voided_at')
                ->update([
                    'voided_at' => $voidedAt,
                    'correction_reason' => $reason,
                ]);

            $this->recalculateGameTeamScores($lockedGame);
            $this->possessionService->syncPossessionAfterVoid($lockedGame, $lockedPlay);

            return $lockedPlay->fresh(['gameEvents']);
        });
    }
}
