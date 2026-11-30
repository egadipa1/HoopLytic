<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Team;
use Illuminate\Database\Eloquent\Model;

trait ResolvesWorkspace
{
    /**
     * Resolve the active workspace team from the current_team route slug.
     */
    protected function resolveWorkspace(string $currentTeamSlug): Team
    {
        return Team::query()->where('slug', $currentTeamSlug)->firstOrFail();
    }

    /**
     * Abort with 403 if the given resource does not belong to the active workspace.
     */
    protected function ensureInWorkspace(Model $model, Team $workspace): void
    {
        abort_if(
            (int) $model->getAttribute('team_id') !== $workspace->id,
            403,
            'This resource does not belong to the active workspace.',
        );
    }
}
