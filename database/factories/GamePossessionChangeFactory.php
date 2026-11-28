<?php

namespace Database\Factories;

use App\Enums\PossessionChangeSource;
use App\Models\Game;
use App\Models\GamePeriod;
use App\Models\GamePlay;
use App\Models\GamePossessionChange;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * @extends Factory<GamePossessionChange>
 */
class GamePossessionChangeFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<GamePossessionChange>
     */
    protected $model = GamePossessionChange::class;

    /**
     * Define the model's default state.
     *
     * Note: created_by is intentionally omitted here so afterMaking() can distinguish
     * omitted created_by (defaults to Game.created_by) from an explicit null override.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'game_id' => null,
            'play_id' => null,
            'game_period_id' => null,
            'clock_seconds' => null,
            'from_game_team_id' => null,
            'to_game_team_id' => null,
            'change_source' => PossessionChangeSource::Automatic,
            'reason' => null,
            'created_at' => now(),
        ];
    }

    /**
     * Configure the model factory to align parent Game, GamePeriod, and created_by.
     */
    public function configure(): static
    {
        return $this->afterMaking(function (GamePossessionChange $change): void {
            if ($change->play_id !== null) {
                $play = $change->relationLoaded('gamePlay') && $change->gamePlay
                    ? $change->gamePlay
                    : GamePlay::find($change->play_id);

                if ($change->game_id === null) {
                    $change->game_id = $play?->game_id;
                }

                if ($change->game_period_id === null) {
                    $change->game_period_id = $play?->game_period_id;
                }
            }

            if ($change->game_period_id !== null && $change->game_id === null) {
                $period = $change->relationLoaded('gamePeriod') && $change->gamePeriod
                    ? $change->gamePeriod
                    : GamePeriod::find($change->game_period_id);

                $change->game_id = $period?->game_id;
            }

            if ($change->game_id === null) {
                $game = Game::factory()->create();
                $change->game_id = $game->id;
            } else {
                $game = $change->relationLoaded('game') && $change->game
                    ? $change->game
                    : Game::find($change->game_id);
            }

            if (! array_key_exists('created_by', $change->getAttributes())) {
                $change->created_by = $game?->created_by;
            }
        });
    }

    /**
     * Define the parent model relationship for the factory.
     *
     * @param  Factory<Model>|Model  $factory
     *
     * @throws InvalidArgumentException if an unsaved parent model is passed.
     */
    public function for($factory, $relationship = null): static
    {
        $resolvedRelationship = $relationship ?? Str::camel(class_basename(
            $factory instanceof Factory ? $factory->modelName() : $factory
        ));

        if (
            in_array($resolvedRelationship, ['game', 'gamePlay', 'gamePeriod', 'fromTeam', 'toTeam', 'creator'], true)
            && $factory instanceof Model
            && (! $factory->exists || $factory->getKey() === null)
        ) {
            throw new InvalidArgumentException("GamePossessionChangeFactory::for() requires a persisted {$resolvedRelationship} model with a valid id.");
        }

        return parent::for($factory, $relationship);
    }

    /**
     * Indicate an automatic possession change.
     */
    public function automatic(?string $reason = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'change_source' => PossessionChangeSource::Automatic,
            'reason' => $reason,
        ]);
    }

    /**
     * Indicate a manual possession change.
     */
    public function manual(?string $reason = 'Manual operator correction'): static
    {
        return $this->state(fn (array $attributes): array => [
            'change_source' => PossessionChangeSource::Manual,
            'reason' => $reason,
        ]);
    }

    /**
     * Indicate an initial possession assignment.
     */
    public function initial(?string $reason = 'Initial possession'): static
    {
        return $this->state(fn (array $attributes): array => [
            'change_source' => PossessionChangeSource::Initial,
            'reason' => $reason,
        ]);
    }

    /**
     * Indicate a period-rule possession change.
     */
    public function periodRule(?string $reason = 'Period rule transition'): static
    {
        return $this->state(fn (array $attributes): array => [
            'change_source' => PossessionChangeSource::PeriodRule,
            'reason' => $reason,
        ]);
    }
}
