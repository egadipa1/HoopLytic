<?php

namespace Database\Factories;

use App\Models\Game;
use App\Models\GamePeriod;
use App\Models\GamePlay;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;
use OverflowException;

/**
 * @extends Factory<GamePlay>
 */
class GamePlayFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<GamePlay>
     */
    protected $model = GamePlay::class;

    /**
     * In-memory registry of allocated sequence numbers per game.
     *
     * @var array<string, list<int>>
     */
    protected static array $allocatedSequences = [];

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'game_id' => null,
            'game_period_id' => null,
            'sequence_number' => null,
            'clock_seconds' => null,
            'score_team_a_before' => 0,
            'score_team_b_before' => 0,
            'score_team_a_after' => 0,
            'score_team_b_after' => 0,
            'possession_before_game_team_id' => null,
            'possession_after_game_team_id' => null,
            'idempotency_key' => null,
            'created_by' => null,
            'created_at' => now(),
            'voided_at' => null,
            'correction_reason' => null,
        ];
    }

    /**
     * Configure the model factory to align Game, GamePeriod, creator, clock,
     * and sequential sequence_number per game.
     */
    public function configure(): static
    {
        return $this->afterMaking(function (GamePlay $play): void {
            [$game, $period] = $this->resolveParents($play);

            $play->created_by ??= $game?->created_by ?? User::factory()->create()->id;
            $play->clock_seconds ??= $period?->duration_seconds ?? 600;

            $gameKey = $this->resolveGameKey($play);
            $usedSequences = $this->getUsedSequences($play, $gameKey);

            if ($play->sequence_number !== null) {
                $sequence = (int) $play->sequence_number;

                if (in_array($sequence, $usedSequences, true)) {
                    $gameIdentifier = $play->game_id ?: 'unknown';
                    throw new OverflowException("Sequence number {$sequence} is already allocated for game [ID: {$gameIdentifier}].");
                }

                $play->sequence_number = $sequence;

                if ($gameKey !== null) {
                    static::$allocatedSequences[$gameKey][] = $sequence;
                }
            } else {
                $nextSequence = empty($usedSequences) ? 1 : max($usedSequences) + 1;
                $play->sequence_number = $nextSequence;

                if ($gameKey !== null) {
                    static::$allocatedSequences[$gameKey][] = $nextSequence;
                }
            }
        })->afterCreating(function (GamePlay $play): void {
            $gameKey = $this->resolveGameKey($play);

            if ($gameKey !== null && isset(static::$allocatedSequences[$gameKey])) {
                static::$allocatedSequences[$gameKey] = array_values(
                    array_filter(
                        static::$allocatedSequences[$gameKey],
                        fn (int $seq): bool => $seq !== (int) $play->sequence_number
                    )
                );
            }
        });
    }

    /**
     * Define the parent model relationship for the factory.
     *
     * @param  Factory<Model>|Model  $factory
     *
     * @throws InvalidArgumentException if an unsaved Game or GamePeriod model is passed.
     */
    public function for($factory, $relationship = null): static
    {
        $resolvedRelationship = $relationship ?? Str::camel(class_basename(
            $factory instanceof Factory ? $factory->modelName() : $factory
        ));

        if ($resolvedRelationship === 'game' && $factory instanceof Model && (! $factory->exists || $factory->getKey() === null)) {
            throw new InvalidArgumentException('GamePlayFactory::for() requires a persisted Game model with a valid id.');
        }

        if ($resolvedRelationship === 'gamePeriod' && $factory instanceof Model && (! $factory->exists || $factory->getKey() === null)) {
            throw new InvalidArgumentException('GamePlayFactory::for() requires a persisted GamePeriod model with a valid id.');
        }

        return parent::for($factory, $relationship);
    }

    /**
     * Resolve or create Game and GamePeriod parents based on provided foreign keys.
     *
     * @return array{0: ?Game, 1: ?GamePeriod}
     */
    protected function resolveParents(GamePlay $play): array
    {
        $hasGame = $play->game_id !== null;
        $hasPeriod = $play->game_period_id !== null;

        if ($hasGame && $hasPeriod) {
            $game = $play->relationLoaded('game') && $play->game
                ? $play->game
                : Game::find($play->game_id);

            $period = $play->relationLoaded('gamePeriod') && $play->gamePeriod
                ? $play->gamePeriod
                : GamePeriod::find($play->game_period_id);

            return [$game, $period];
        }

        if ($hasGame) {
            $game = $play->relationLoaded('game') && $play->game
                ? $play->game
                : Game::find($play->game_id);

            $period = $game !== null ? $this->resolvePeriodForGame($game) : null;
            $play->game_period_id = $period?->id;

            return [$game, $period];
        }

        if ($hasPeriod) {
            $period = $play->relationLoaded('gamePeriod') && $play->gamePeriod
                ? $play->gamePeriod
                : GamePeriod::with('game')->find($play->game_period_id);

            $game = $period?->game;
            $play->game_id = $period?->game_id;

            return [$game, $period];
        }

        $game = Game::factory()->create();
        $period = GamePeriod::factory()->for($game)->create();

        $play->game_id = $game->id;
        $play->game_period_id = $period->id;

        return [$game, $period];
    }

    /**
     * Resolve an existing period for the game (currentPeriod first, then latest),
     * or create a single initial period if none exist.
     */
    protected function resolvePeriodForGame(Game $game): GamePeriod
    {
        $currentPeriod = GamePeriod::where('game_id', $game->id)
            ->where('period_number', $game->current_period_number)
            ->first();

        if ($currentPeriod !== null) {
            return $currentPeriod;
        }

        $latestPeriod = GamePeriod::where('game_id', $game->id)
            ->orderByDesc('period_number')
            ->first();

        if ($latestPeriod !== null) {
            return $latestPeriod;
        }

        return GamePeriod::factory()->for($game)->create();
    }

    /**
     * Resolve a unique key representing the play's parent game.
     */
    protected function resolveGameKey(GamePlay $play): ?string
    {
        if ($play->game_id) {
            return (string) $play->game_id;
        }

        return null;
    }

    /**
     * Get all sequence numbers already allocated in the database or in-memory registry for this game.
     *
     * @return list<int>
     */
    protected function getUsedSequences(GamePlay $play, ?string $gameKey): array
    {
        $usedSequences = [];

        if ($play->game_id) {
            $usedSequences = GamePlay::where('game_id', $play->game_id)
                ->pluck('sequence_number')
                ->map(fn ($seq): int => (int) $seq)
                ->all();
        }

        if ($gameKey !== null && isset(static::$allocatedSequences[$gameKey])) {
            $usedSequences = array_values(array_unique(array_merge($usedSequences, static::$allocatedSequences[$gameKey])));
        }

        return $usedSequences;
    }

    /**
     * Reset the in-memory sequence allocation tracking.
     */
    public static function resetAllocations(): void
    {
        static::$allocatedSequences = [];
    }

    /**
     * Indicate that the play has been voided / corrected.
     */
    public function voided(?string $reason = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'voided_at' => now(),
            'correction_reason' => $reason ?? 'Corrected by operator',
        ]);
    }

    /**
     * Indicate that the play is active (not voided).
     */
    public function active(): static
    {
        return $this->state(fn (array $attributes): array => [
            'voided_at' => null,
            'correction_reason' => null,
        ]);
    }

    /**
     * Assign an idempotency key (or generate a UUID when omitted).
     */
    public function withIdempotencyKey(?string $key = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'idempotency_key' => $key ?? (string) Str::uuid(),
        ]);
    }
}
