<?php

namespace App\Policies;

use App\Enums\TeamPermission;
use App\Models\Player;
use App\Models\User;

class PlayerPolicy
{
    /**
     * Determine whether the user can view the player.
     */
    public function view(User $user, Player $player): bool
    {
        $basketballTeam = $player->basketballTeam;

        if ($basketballTeam === null) {
            return false;
        }

        if ($basketballTeam->team !== null) {
            return $user->belongsToTeam($basketballTeam->team);
        }

        return $basketballTeam->user_id === $user->id;
    }

    /**
     * Determine whether the user can update the player.
     */
    public function update(User $user, Player $player): bool
    {
        $basketballTeam = $player->basketballTeam;

        if ($basketballTeam === null) {
            return false;
        }

        if ($basketballTeam->team !== null) {
            return $user->belongsToTeam($basketballTeam->team)
                && ($user->hasTeamPermission($basketballTeam->team, TeamPermission::UpdateTeam)
                    || $basketballTeam->user_id === $user->id);
        }

        return $basketballTeam->user_id === $user->id;
    }

    /**
     * Determine whether the user can delete the player.
     */
    public function delete(User $user, Player $player): bool
    {
        return $this->update($user, $player);
    }
}
