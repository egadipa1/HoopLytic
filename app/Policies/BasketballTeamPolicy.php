<?php

namespace App\Policies;

use App\Enums\TeamPermission;
use App\Models\BasketballTeam;
use App\Models\User;

class BasketballTeamPolicy
{
    /**
     * Determine whether the user can view the basketball team.
     */
    public function view(User $user, BasketballTeam $basketballTeam): bool
    {
        if ($basketballTeam->team !== null) {
            return $user->belongsToTeam($basketballTeam->team);
        }

        return $basketballTeam->user_id === $user->id;
    }

    /**
     * Determine whether the user can update the basketball team.
     */
    public function update(User $user, BasketballTeam $basketballTeam): bool
    {
        if ($basketballTeam->team !== null) {
            return $user->belongsToTeam($basketballTeam->team)
                && ($user->hasTeamPermission($basketballTeam->team, TeamPermission::UpdateTeam)
                    || $basketballTeam->user_id === $user->id);
        }

        return $basketballTeam->user_id === $user->id;
    }

    /**
     * Determine whether the user can delete the basketball team.
     */
    public function delete(User $user, BasketballTeam $basketballTeam): bool
    {
        if ($basketballTeam->team !== null) {
            return $user->belongsToTeam($basketballTeam->team)
                && ($user->hasTeamPermission($basketballTeam->team, TeamPermission::UpdateTeam)
                    || $basketballTeam->user_id === $user->id);
        }

        return $basketballTeam->user_id === $user->id;
    }
}
