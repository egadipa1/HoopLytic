<?php

namespace App\Http\Controllers;

use App\Actions\EndGame;
use App\Actions\EndGamePeriod;
use App\Actions\PauseGame;
use App\Actions\ResumeGame;
use App\Actions\StartGame;
use App\Actions\StartNextPeriod;
use App\Http\Controllers\Concerns\ResolvesWorkspace;
use App\Models\Game;
use App\Models\GameTeam;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class LiveGameLifecycleController extends Controller
{
    use ResolvesWorkspace;

    /**
     * Start a READY game and its first period.
     */
    public function start(Request $request, string $currentTeam, Game $game, StartGame $startGame): RedirectResponse
    {
        $this->ensureInWorkspace($game, $this->resolveWorkspace($currentTeam));
        Gate::authorize('update', $game);

        $validated = $request->validate([
            'initial_possession_game_team_id' => ['nullable', 'integer'],
            'start_clock' => ['nullable', 'boolean'],
        ]);

        $initialTeam = $this->resolveGameTeam($game, $validated['initial_possession_game_team_id'] ?? null, 'initial_possession_game_team_id');

        $startGame->execute(
            game: $game,
            initialPossessionTeam: $initialTeam,
            actorUserId: $request->user()->id,
            startClock: (bool) ($validated['start_clock'] ?? true),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Game started.'),
        ]);

        return back();
    }

    /**
     * Pause a LIVE game and freeze the clock.
     */
    public function pause(Request $request, string $currentTeam, Game $game, PauseGame $pauseGame): RedirectResponse
    {
        $this->ensureInWorkspace($game, $this->resolveWorkspace($currentTeam));
        Gate::authorize('update', $game);

        $pauseGame->execute($game, $request->user()->id);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Game paused.'),
        ]);

        return back();
    }

    /**
     * Resume a PAUSED game back to LIVE.
     */
    public function resume(Request $request, string $currentTeam, Game $game, ResumeGame $resumeGame): RedirectResponse
    {
        $this->ensureInWorkspace($game, $this->resolveWorkspace($currentTeam));
        Gate::authorize('update', $game);

        $validated = $request->validate([
            'start_clock' => ['nullable', 'boolean'],
        ]);

        $resumeGame->execute(
            game: $game,
            actorUserId: $request->user()->id,
            startClock: (bool) ($validated['start_clock'] ?? true),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Game resumed.'),
        ]);

        return back();
    }

    /**
     * End the active LIVE period.
     */
    public function endPeriod(Request $request, string $currentTeam, Game $game, EndGamePeriod $endGamePeriod): RedirectResponse
    {
        $this->ensureInWorkspace($game, $this->resolveWorkspace($currentTeam));
        Gate::authorize('update', $game);

        $endGamePeriod->execute($game, actorUserId: $request->user()->id);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Period ended.'),
        ]);

        return back();
    }

    /**
     * Start the next regulation or overtime period.
     */
    public function startNextPeriod(Request $request, string $currentTeam, Game $game, StartNextPeriod $startNextPeriod): RedirectResponse
    {
        $this->ensureInWorkspace($game, $this->resolveWorkspace($currentTeam));
        Gate::authorize('update', $game);

        $validated = $request->validate([
            'duration_seconds' => ['nullable', 'integer', 'min:0'],
            'possession_game_team_id' => ['nullable', 'integer'],
            'start_clock' => ['nullable', 'boolean'],
        ]);

        $possessionTeam = $this->resolveGameTeam($game, $validated['possession_game_team_id'] ?? null, 'possession_game_team_id');

        $startNextPeriod->execute(
            game: $game,
            durationSeconds: isset($validated['duration_seconds']) ? (int) $validated['duration_seconds'] : null,
            possessionTeam: $possessionTeam,
            actorUserId: $request->user()->id,
            startClock: (bool) ($validated['start_clock'] ?? true),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Next period started.'),
        ]);

        return back();
    }

    /**
     * Finish the game with operator confirmation.
     */
    public function finish(Request $request, string $currentTeam, Game $game, EndGame $endGame): RedirectResponse
    {
        $this->ensureInWorkspace($game, $this->resolveWorkspace($currentTeam));
        Gate::authorize('update', $game);

        $validated = $request->validate([
            'operator_confirmed' => ['nullable', 'boolean'],
        ]);

        $endGame->execute(
            game: $game,
            actorUserId: $request->user()->id,
            operatorConfirmed: (bool) ($validated['operator_confirmed'] ?? false),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Game finished.'),
        ]);

        return back();
    }

    /**
     * Resolve an optional GameTeam belonging to the given game.
     */
    private function resolveGameTeam(Game $game, mixed $teamId, string $field): ?GameTeam
    {
        if ($teamId === null) {
            return null;
        }

        $team = $game->gameTeams()->whereKey((int) $teamId)->first();

        if ($team === null) {
            throw ValidationException::withMessages([
                $field => 'The selected team does not belong to this game.',
            ]);
        }

        return $team;
    }
}
