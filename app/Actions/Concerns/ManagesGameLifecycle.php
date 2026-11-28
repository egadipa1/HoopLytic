<?php

namespace App\Actions\Concerns;

use App\Enums\PeriodStatus;
use App\Models\Game;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

trait ManagesGameLifecycle
{
    /**
     * Ensure the acting user is authorized to manage this game.
     *
     * @throws AuthorizationException
     */
    protected function ensureGameAuthorized(Game $game, ?int $actorUserId): void
    {
        if ($actorUserId !== null && $game->created_by !== $actorUserId) {
            throw new AuthorizationException('You are not authorized to manage this game.');
        }
    }

    /**
     * Ensure no period in the game is currently LIVE.
     *
     * @throws ValidationException
     */
    protected function ensureNoLivePeriod(Game $game): void
    {
        $hasLive = $game->gamePeriods()
            ->where('status', PeriodStatus::Live->value)
            ->exists();

        if ($hasLive) {
            throw ValidationException::withMessages([
                'period' => 'Another period is already active for this game.',
            ]);
        }
    }
}
