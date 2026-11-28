<?php

namespace Database\Factories;

use App\Models\Game;
use App\Models\GameOfficial;
use App\Models\Official;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * @extends Factory<GameOfficial>
 */
class GameOfficialFactory extends Factory
{
    /**
     * Sentinel value used to distinguish omitted snapshot attributes from explicit null overrides.
     */
    private const string UNSET_SENTINEL = '__GAME_OFFICIAL_FACTORY_UNSET__';

    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<GameOfficial>
     */
    protected $model = GameOfficial::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'game_id' => Game::factory(),
            'official_id' => null,
            'name_snapshot' => self::UNSET_SENTINEL,
            'country_snapshot' => self::UNSET_SENTINEL,
            'role' => fake()->randomElement(['Crew Chief', 'Umpire']),
            'shirt_number' => fake()->optional()->numerify('##'),
        ];
    }

    /**
     * Configure the model factory to copy snapshots from master Official when omitted,
     * while preserving explicit non-null and explicit null overrides.
     */
    public function configure(): static
    {
        return $this->afterMaking(function (GameOfficial $gameOfficial): void {
            $official = $this->resolveMasterOfficial($gameOfficial);

            if ($gameOfficial->name_snapshot === self::UNSET_SENTINEL) {
                $gameOfficial->name_snapshot = $official?->name ?? fake()->name();
            }

            if ($gameOfficial->country_snapshot === self::UNSET_SENTINEL) {
                $gameOfficial->country_snapshot = $official !== null
                    ? $official->country
                    : fake()->optional()->country();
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
            throw new InvalidArgumentException('GameOfficialFactory::for() requires a persisted Game model with a valid id.');
        }

        return parent::for($factory, $relationship);
    }

    /**
     * Resolve the linked master Official model if official_id is set.
     */
    protected function resolveMasterOfficial(GameOfficial $gameOfficial): ?Official
    {
        if ($gameOfficial->official_id === null) {
            return null;
        }

        if ($gameOfficial->relationLoaded('official') && $gameOfficial->official) {
            return $gameOfficial->official;
        }

        return Official::find($gameOfficial->official_id);
    }

    /**
     * Indicate that the game official is a temporary / ad-hoc official.
     */
    public function temporary(): static
    {
        return $this->state(fn (array $attributes): array => [
            'official_id' => null,
        ]);
    }

    /**
     * Link the game official to a master Official (snapshots are synced in afterMaking).
     */
    public function fromOfficial(Official $official): static
    {
        return $this->state(fn (array $attributes): array => [
            'official_id' => $official->id,
        ]);
    }

    /**
     * Set a specific role for the game official.
     */
    public function role(string $role): static
    {
        return $this->state(fn (array $attributes): array => [
            'role' => $role,
        ]);
    }

    /**
     * Indicate that the game official's role is Crew Chief.
     */
    public function crewChief(): static
    {
        return $this->role('Crew Chief');
    }

    /**
     * Indicate that the game official's role is Umpire.
     */
    public function umpire(): static
    {
        return $this->role('Umpire');
    }
}
