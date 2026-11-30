<?php

namespace App\Policies;

use App\Enums\TeamPermission;
use App\Models\Tournament;
use App\Models\User;

class TournamentPolicy
{
    /**
     * Determine whether the user can view the tournament.
     */
    public function view(User $user, Tournament $tournament): bool
    {
        if ($tournament->team !== null) {
            return $user->belongsToTeam($tournament->team);
        }

        return $tournament->created_by === $user->id;
    }

    /**
     * Determine whether the user can update the tournament.
     */
    public function update(User $user, Tournament $tournament): bool
    {
        if ($tournament->team !== null) {
            return $user->belongsToTeam($tournament->team)
                && ($user->hasTeamPermission($tournament->team, TeamPermission::UpdateTeam)
                    || $tournament->created_by === $user->id);
        }

        return $tournament->created_by === $user->id;
    }

    /**
     * Determine whether the user can delete the tournament.
     */
    public function delete(User $user, Tournament $tournament): bool
    {
        if ($tournament->team !== null) {
            return $user->belongsToTeam($tournament->team)
                && ($user->hasTeamPermission($tournament->team, TeamPermission::UpdateTeam)
                    || $tournament->created_by === $user->id);
        }

        return $tournament->created_by === $user->id;
    }
}
