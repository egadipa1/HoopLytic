<?php

namespace App\Actions;

use App\Actions\Concerns\HandlesGamePlayPayload;
use App\Models\Game;
use App\Models\GameEvent;
use App\Models\GamePlay;
use App\Services\PossessionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateGamePlay
{
    use HandlesGamePlayPayload;

    public function __construct(public PossessionService $possessionService) {}

    /**
     * Update an existing GamePlay and atomically replace its GameEvents.
     *
     * @param  array{
     *     game_period_id?: int,
     *     clock_seconds?: int,
     *     correction_reason?: string|null,
     *     updated_by?: int|null,
     *     events: array<int, array<string, mixed>>
     * }  $payload
     */
    public function execute(Game $game, GamePlay $play, array $payload): GamePlay
    {
        return DB::transaction(function () use ($game, $play, $payload): GamePlay {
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
                    'play' => 'Cannot update a voided play.',
                ]);
            }

            $this->ensureGameIsRecordable($lockedGame);

            $periodId = isset($payload['game_period_id'])
                ? (int) $payload['game_period_id']
                : $lockedPlay->game_period_id;

            $period = $this->resolveValidPeriod($lockedGame, $periodId);
            $normalizedEvents = $this->validateAndNormalizeEvents($lockedGame, $payload['events'] ?? []);

            $correctionReason = array_key_exists('correction_reason', $payload) && $payload['correction_reason'] !== null
                ? (string) $payload['correction_reason']
                : 'Replaced by play update';

            $lockedPlay->gameEvents()
                ->whereNull('voided_at')
                ->update([
                    'voided_at' => now(),
                    'correction_reason' => $correctionReason,
                ]);

            $nextEventSequence = ((int) $lockedPlay->gameEvents()->max('sequence_number')) + 1;
            $createdEvents = collect();

            foreach ($normalizedEvents as $offset => $eventData) {
                $createdEvents->push(GameEvent::create([
                    ...$eventData,
                    'sequence_number' => $nextEventSequence + $offset,
                    'play_id' => $lockedPlay->id,
                    'created_at' => now(),
                ]));
            }

            $lockedPlay->game_period_id = $period->id;

            if (isset($payload['clock_seconds'])) {
                $lockedPlay->clock_seconds = (int) $payload['clock_seconds'];
            }

            if (array_key_exists('correction_reason', $payload)) {
                $lockedPlay->correction_reason = $payload['correction_reason'] !== null
                    ? (string) $payload['correction_reason']
                    : null;
            }

            $scoresAfter = $this->recalculateGameTeamScores($lockedGame);
            $lockedPlay->score_team_a_after = $scoresAfter['A'];
            $lockedPlay->score_team_b_after = $scoresAfter['B'];
            $lockedPlay->save();

            $actorUserId = array_key_exists('updated_by', $payload)
                ? ($payload['updated_by'] !== null ? (int) $payload['updated_by'] : null)
                : $lockedPlay->created_by;

            $this->possessionService->syncPossessionAfterUpdate(
                game: $lockedGame,
                play: $lockedPlay,
                newEvents: $createdEvents,
                actorUserId: $actorUserId,
            );

            return $lockedPlay->fresh(['gameEvents']);
        });
    }
}
