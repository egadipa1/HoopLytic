<?php

namespace App\Services;

use App\Enums\GameStatus;
use App\Enums\PeriodStatus;
use App\Models\Game;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

class GameClockService
{
    /**
     * Calculate the authoritative remaining clock seconds for a game at the given timestamp.
     */
    public function getRemainingSeconds(Game $game, ?CarbonInterface $asOf = null): int
    {
        $storedSeconds = max(0, (int) $game->clock_remaining_seconds);

        if (
            ! $game->clock_running
            || $game->clock_updated_at === null
            || $game->status !== GameStatus::Live
            || ! $this->hasLivePeriod($game)
        ) {
            return $storedSeconds;
        }

        $now = ($asOf ?? now())->utc();
        $elapsed = max(0, (int) $game->clock_updated_at->utc()->diffInSeconds($now, false));

        return max(0, $storedSeconds - $elapsed);
    }

    /**
     * Start the game clock when the game and current period are both LIVE.
     */
    public function start(Game $game, ?CarbonInterface $at = null): Game
    {
        if ($game->status !== GameStatus::Live) {
            throw ValidationException::withMessages([
                'clock' => 'Clock can only run when the game is LIVE.',
            ]);
        }

        if (! $this->hasLivePeriod($game)) {
            throw ValidationException::withMessages([
                'clock' => 'Clock can only run when an active period is LIVE.',
            ]);
        }

        if ($game->clock_running) {
            return $game;
        }

        $game->clock_running = true;
        $game->clock_updated_at = $at ?? now();
        $game->save();

        return $game;
    }

    /**
     * Pause the game clock and persist the remaining seconds.
     */
    public function pause(Game $game, ?CarbonInterface $at = null): Game
    {
        $timestamp = $at ?? now();
        $remaining = $this->getRemainingSeconds($game, $timestamp);

        $game->clock_remaining_seconds = $remaining;
        $game->clock_running = false;
        $game->clock_updated_at = $timestamp;
        $game->save();

        return $game;
    }

    /**
     * Resume the game clock from its paused state.
     */
    public function resume(Game $game, ?CarbonInterface $at = null): Game
    {
        return $this->start($game, $at);
    }

    /**
     * Stop the game clock when ending a period or finishing a game.
     */
    public function stop(Game $game, ?CarbonInterface $at = null): Game
    {
        return $this->pause($game, $at);
    }

    /**
     * Reset the clock for a newly started period without starting it automatically.
     */
    public function resetForPeriod(Game $game, int $durationSeconds, ?CarbonInterface $at = null): Game
    {
        $game->clock_remaining_seconds = max(0, $durationSeconds);
        $game->clock_running = false;
        $game->clock_updated_at = $at ?? now();
        $game->save();

        return $game;
    }

    /**
     * Determine whether the game clock has reached zero.
     */
    public function isExpired(Game $game, ?CarbonInterface $asOf = null): bool
    {
        return $this->getRemainingSeconds($game, $asOf) === 0;
    }

    /**
     * Check whether the game currently has a LIVE period.
     */
    private function hasLivePeriod(Game $game): bool
    {
        return $game->gamePeriods()
            ->where('status', PeriodStatus::Live->value)
            ->exists();
    }
}
