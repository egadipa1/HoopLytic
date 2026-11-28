<?php

namespace Database\Factories;

use App\Enums\PeriodStatus;
use App\Enums\PeriodType;
use App\Models\Game;
use App\Models\GamePeriod;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;
use OverflowException;

/**
 * @extends Factory<GamePeriod>
 */
class GamePeriodFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<GamePeriod>
     */
    protected $model = GamePeriod::class;

    /**
     * In-memory registry of allocated period numbers per game.
     *
     * @var array<string, list<int>>
     */
    protected static array $allocatedPeriods = [];

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'game_id' => Game::factory(),
            'period_number' => null,
            'period_type' => PeriodType::Regulation,
            'duration_seconds' => 600,
            'started_at' => null,
            'ended_at' => null,
            'status' => PeriodStatus::Pending,
        ];
    }

    /**
     * Configure the model factory to allocate sequential period numbers per game
     * and ensure status-consistent timestamps without altering explicit overrides.
     */
    public function configure(): static
    {
        return $this->afterMaking(function (GamePeriod $period): void {
            $gameKey = $this->resolveGameKey($period);
            $usedNumbers = $this->getUsedPeriodNumbers($period, $gameKey);

            if ($period->period_number !== null) {
                $number = (int) $period->period_number;

                if (in_array($number, $usedNumbers, true)) {
                    $gameIdentifier = $period->game_id ?: 'unknown';
                    throw new OverflowException("Period number {$number} is already allocated for game [ID: {$gameIdentifier}].");
                }

                $period->period_number = $number;

                if ($gameKey !== null) {
                    static::$allocatedPeriods[$gameKey][] = $number;
                }
            } else {
                $nextNumber = empty($usedNumbers) ? 1 : max($usedNumbers) + 1;
                $period->period_number = $nextNumber;

                if ($gameKey !== null) {
                    static::$allocatedPeriods[$gameKey][] = $nextNumber;
                }
            }

            $this->populateTimestamps($period);
        })->afterCreating(function (GamePeriod $period): void {
            $gameKey = $this->resolveGameKey($period);

            if ($gameKey !== null && isset(static::$allocatedPeriods[$gameKey])) {
                static::$allocatedPeriods[$gameKey] = array_values(
                    array_filter(
                        static::$allocatedPeriods[$gameKey],
                        fn (int $num): bool => $num !== (int) $period->period_number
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
     * @throws InvalidArgumentException if an unsaved Game model is passed.
     */
    public function for($factory, $relationship = null): static
    {
        $resolvedRelationship = $relationship ?? Str::camel(class_basename(
            $factory instanceof Factory ? $factory->modelName() : $factory
        ));

        if ($resolvedRelationship === 'game' && $factory instanceof Model && (! $factory->exists || $factory->getKey() === null)) {
            throw new InvalidArgumentException('GamePeriodFactory::for() requires a persisted Game model with a valid id.');
        }

        return parent::for($factory, $relationship);
    }

    /**
     * Resolve a unique key representing the period's parent game.
     */
    protected function resolveGameKey(GamePeriod $period): ?string
    {
        if ($period->game_id) {
            return (string) $period->game_id;
        }

        return null;
    }

    /**
     * Get all period numbers already allocated in the database or in-memory registry for this game.
     *
     * @return list<int>
     */
    protected function getUsedPeriodNumbers(GamePeriod $period, ?string $gameKey): array
    {
        $usedNumbers = [];

        if ($period->game_id) {
            $usedNumbers = GamePeriod::where('game_id', $period->game_id)
                ->pluck('period_number')
                ->map(fn ($num): int => (int) $num)
                ->all();
        }

        if ($gameKey !== null && isset(static::$allocatedPeriods[$gameKey])) {
            $usedNumbers = array_values(array_unique(array_merge($usedNumbers, static::$allocatedPeriods[$gameKey])));
        }

        return $usedNumbers;
    }

    /**
     * Populate started_at / ended_at timestamps based on status if not explicitly provided.
     */
    protected function populateTimestamps(GamePeriod $period): void
    {
        if ($period->status === PeriodStatus::Live) {
            $period->started_at ??= now();

            return;
        }

        if ($period->status === PeriodStatus::Ended) {
            $endedAt = $period->ended_at ?? now();
            $period->ended_at = $endedAt;
            $period->started_at ??= $endedAt->copy()->subSeconds($period->duration_seconds ?? 600);
        }
    }

    /**
     * Reset the in-memory period allocation tracking.
     */
    public static function resetAllocations(): void
    {
        static::$allocatedPeriods = [];
    }

    /**
     * Indicate that the period is a regulation period.
     */
    public function regulation(): static
    {
        return $this->state(fn (array $attributes): array => [
            'period_type' => PeriodType::Regulation,
        ]);
    }

    /**
     * Indicate that the period is an overtime period.
     */
    public function overtime(): static
    {
        return $this->state(fn (array $attributes): array => [
            'period_type' => PeriodType::Overtime,
        ]);
    }

    /**
     * Indicate that the period is pending.
     */
    public function pending(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => PeriodStatus::Pending,
            'started_at' => null,
            'ended_at' => null,
        ]);
    }

    /**
     * Indicate that the period is currently live.
     */
    public function live(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => PeriodStatus::Live,
            'ended_at' => null,
        ]);
    }

    /**
     * Indicate that the period has ended.
     */
    public function ended(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => PeriodStatus::Ended,
        ]);
    }
}
