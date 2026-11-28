<?php

namespace App\Actions;

use App\Actions\Concerns\HandlesGameSetupPayload;
use App\Enums\GameStatus;
use App\Models\Game;
use App\Models\GameOfficial;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ManageGameOfficials
{
    use HandlesGameSetupPayload;

    /**
     * Sync the officials assigned to a game before it is finished or cancelled.
     *
     * @param  array<int, array<string, mixed>>  $officialsPayload
     * @return Collection<int, GameOfficial>
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function execute(Game $game, User $actor, array $officialsPayload): Collection
    {
        return DB::transaction(function () use ($game, $actor, $officialsPayload): Collection {
            $lockedGame = Game::query()
                ->whereKey($game->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedGame->created_by !== $actor->id) {
                throw new AuthorizationException('You are not authorized to manage officials for this game.');
            }

            if (in_array($lockedGame->status, [GameStatus::Finished, GameStatus::Cancelled], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Cannot modify officials on a finished or cancelled game.',
                ]);
            }

            $normalized = $this->validateAndNormalizeOfficials($officialsPayload, $actor->id);
            $this->replaceGameOfficials($lockedGame, $normalized);

            return $lockedGame->gameOfficials()->orderBy('id')->get();
        });
    }
}
