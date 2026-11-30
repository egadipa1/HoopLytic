<?php

namespace App\Http\Controllers;

use App\Actions\RecordGamePlay;
use App\Actions\UpdateGamePlay;
use App\Actions\VoidGamePlay;
use App\Http\Controllers\Concerns\ResolvesWorkspace;
use App\Models\Game;
use App\Models\GamePlay;
use App\Services\GameClockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class LiveGamePlayController extends Controller
{
    use ResolvesWorkspace;

    /**
     * Record a new GamePlay and its related GameEvents.
     */
    public function store(
        Request $request,
        string $currentTeam,
        Game $game,
        RecordGamePlay $recordGamePlay,
        GameClockService $clockService,
    ): RedirectResponse {
        $this->ensureInWorkspace($game, $this->resolveWorkspace($currentTeam));
        Gate::authorize('update', $game);

        $validated = $request->validate([
            'game_period_id' => ['nullable', 'integer'],
            'clock_seconds' => ['nullable', 'integer', 'min:0'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'events' => ['required', 'array', 'min:1'],
            'events.*.event_role' => ['required', 'string'],
            'events.*.event_type' => ['nullable', 'string'],
            'events.*.event_subtype' => ['nullable', 'string', 'max:100'],
            'events.*.game_team_id' => ['nullable', 'integer'],
            'events.*.game_player_id' => ['nullable', 'integer'],
            'events.*.related_game_player_id' => ['nullable', 'integer'],
            'events.*.shot_value' => ['nullable', 'integer', 'in:1,2'],
            'events.*.points_awarded' => ['nullable', 'integer', 'min:0', 'max:2'],
            'events.*.result' => ['nullable', 'string', 'max:20'],
            'events.*.court_x' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'events.*.court_y' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'events.*.sequence_number' => ['nullable', 'integer', 'min:1'],
        ]);

        $payload = [
            ...$validated,
            'clock_seconds' => $validated['clock_seconds'] ?? $clockService->getRemainingSeconds($game),
            'created_by' => $request->user()->id,
        ];

        $recordGamePlay->execute($game, $payload);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Play recorded.'),
        ]);

        return back();
    }

    /**
     * Update an existing GamePlay while preserving audit history.
     */
    public function update(
        Request $request,
        string $currentTeam,
        Game $game,
        GamePlay $play,
        UpdateGamePlay $updateGamePlay,
    ): RedirectResponse {
        $this->ensureInWorkspace($game, $this->resolveWorkspace($currentTeam));
        Gate::authorize('update', $game);

        $validated = $request->validate([
            'game_period_id' => ['nullable', 'integer'],
            'clock_seconds' => ['nullable', 'integer', 'min:0'],
            'correction_reason' => ['nullable', 'string', 'max:500'],
            'events' => ['required', 'array', 'min:1'],
            'events.*.event_role' => ['required', 'string'],
            'events.*.event_type' => ['nullable', 'string'],
            'events.*.event_subtype' => ['nullable', 'string', 'max:100'],
            'events.*.game_team_id' => ['nullable', 'integer'],
            'events.*.game_player_id' => ['nullable', 'integer'],
            'events.*.related_game_player_id' => ['nullable', 'integer'],
            'events.*.shot_value' => ['nullable', 'integer', 'in:1,2'],
            'events.*.points_awarded' => ['nullable', 'integer', 'min:0', 'max:2'],
            'events.*.result' => ['nullable', 'string', 'max:20'],
            'events.*.court_x' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'events.*.court_y' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'events.*.sequence_number' => ['nullable', 'integer', 'min:1'],
        ]);

        $updateGamePlay->execute($game, $play, [
            ...$validated,
            'updated_by' => $request->user()->id,
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Play updated.'),
        ]);

        return back();
    }

    /**
     * Soft-void a GamePlay and recalculate scores and possession.
     */
    public function void(
        Request $request,
        string $currentTeam,
        Game $game,
        GamePlay $play,
        VoidGamePlay $voidGamePlay,
    ): RedirectResponse {
        $this->ensureInWorkspace($game, $this->resolveWorkspace($currentTeam));
        Gate::authorize('update', $game);

        $validated = $request->validate([
            'correction_reason' => ['required', 'string', 'min:2', 'max:500'],
        ]);

        $voidGamePlay->execute($game, $play, $validated['correction_reason']);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Play voided.'),
        ]);

        return back();
    }
}
