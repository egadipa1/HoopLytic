<?php

namespace App\Actions;

use App\Actions\Concerns\HandlesGamePlayPayload;
use App\Models\Game;
use App\Models\GameEvent;
use App\Models\GamePlay;
use App\Services\PossessionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordGamePlay
{
    use HandlesGamePlayPayload;

    public function __construct(public PossessionService $possessionService) {}

    /**
     * Record a new GamePlay and its GameEvents atomically.
     *
     * @param  array{
     *     game_period_id?: int,
     *     clock_seconds?: int,
     *     idempotency_key?: string|null,
     *     created_by?: int|null,
     *     events: array<int, array<string, mixed>>
     * }  $payload
     */
    public function execute(Game $game, array $payload): GamePlay
    {
        $idempotencyKey = isset($payload['idempotency_key']) && $payload['idempotency_key'] !== ''
            ? (string) $payload['idempotency_key']
            : null;

        return DB::transaction(function () use ($game, $payload, $idempotencyKey): GamePlay {
            $lockedGame = Game::query()
                ->whereKey($game->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($idempotencyKey !== null) {
                $existingPlay = GamePlay::query()
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();

                if ($existingPlay !== null) {
                    if ($existingPlay->game_id !== $lockedGame->id) {
                        throw ValidationException::withMessages([
                            'idempotency_key' => 'Idempotency key has already been used for another game.',
                        ]);
                    }

                    return $existingPlay->load('gameEvents');
                }
            }

            $this->ensureGameIsRecordable($lockedGame);

            $periodId = isset($payload['game_period_id'])
                ? (int) $payload['game_period_id']
                : ($lockedGame->currentPeriod()->value('id') ?? 0);

            $period = $this->resolveValidPeriod($lockedGame, $periodId);
            $normalizedEvents = $this->validateAndNormalizeEvents($lockedGame, $payload['events'] ?? []);

            $nextSequence = ((int) GamePlay::query()
                ->where('game_id', $lockedGame->id)
                ->max('sequence_number')) + 1;

            $clockSeconds = isset($payload['clock_seconds'])
                ? (int) $payload['clock_seconds']
                : $lockedGame->clock_remaining_seconds;

            $scoresBefore = $this->getCurrentSideScores($lockedGame);
            $possessionBefore = $lockedGame->possession_game_team_id;
            $actorUserId = array_key_exists('created_by', $payload)
                ? ($payload['created_by'] !== null ? (int) $payload['created_by'] : null)
                : $lockedGame->created_by;

            $play = GamePlay::create([
                'game_id' => $lockedGame->id,
                'game_period_id' => $period->id,
                'sequence_number' => $nextSequence,
                'clock_seconds' => $clockSeconds,
                'score_team_a_before' => $scoresBefore['A'],
                'score_team_b_before' => $scoresBefore['B'],
                'score_team_a_after' => $scoresBefore['A'],
                'score_team_b_after' => $scoresBefore['B'],
                'possession_before_game_team_id' => $possessionBefore,
                'possession_after_game_team_id' => $possessionBefore,
                'idempotency_key' => $idempotencyKey,
                'created_by' => $actorUserId,
                'created_at' => now(),
            ]);

            $createdEvents = collect();

            foreach ($normalizedEvents as $eventData) {
                $createdEvents->push(GameEvent::create([
                    ...$eventData,
                    'play_id' => $play->id,
                    'created_at' => now(),
                ]));
            }

            $scoresAfter = $this->recalculateGameTeamScores($lockedGame);
            $play->score_team_a_after = $scoresAfter['A'];
            $play->score_team_b_after = $scoresAfter['B'];
            $play->save();

            $this->possessionService->applyPlayPossession(
                game: $lockedGame,
                play: $play,
                events: $createdEvents,
                actorUserId: $actorUserId,
            );

            return $play->fresh(['gameEvents']);
        });
    }
}
