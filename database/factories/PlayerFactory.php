<?php

namespace Database\Factories;

use App\Models\BasketballTeam;
use App\Models\Player;
use Illuminate\Database\Eloquent\Factories\Factory;
use OverflowException;

/**
 * @extends Factory<Player>
 */
class PlayerFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<Player>
     */
    protected $model = Player::class;

    /**
     * In-memory registry of allocated jersey numbers per basketball team.
     * Keyed by basketball_team_id (or team instance hash).
     *
     * @var array<string, list<string>>
     */
    protected static array $allocatedJerseys = [];

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'basketball_team_id' => BasketballTeam::factory(),
            'name' => fake()->name(),
            'jersey_number' => null, // Allocated dynamically in configure()
            'photo' => null,
            'position' => fake()->randomElement(['Guard', 'Forward', 'Center', null]),
            'is_captain' => false,
        ];
    }

    /**
     * Configure the model factory.
     */
    public function configure(): static
    {
        return $this->afterMaking(function (Player $player) {
            $teamKey = $this->resolveTeamKey($player);

            // 1. If jersey_number was explicitly provided by the caller, respect it
            if ($player->jersey_number !== null) {
                if ($teamKey !== null) {
                    static::$allocatedJerseys[$teamKey][] = (string) $player->jersey_number;
                }

                return;
            }

            // 2. Otherwise, dynamically allocate an available unique jersey number (0-99)
            $allocatedNumber = $this->allocateJerseyNumber($player, $teamKey);
            $player->jersey_number = $allocatedNumber;

            if ($teamKey !== null) {
                static::$allocatedJerseys[$teamKey][] = $allocatedNumber;
            }
        })->afterCreating(function (Player $player) {
            // Once persisted to the database, remove from in-memory tracking so database is the source of truth
            $teamKey = $this->resolveTeamKey($player);
            if ($teamKey !== null && isset(static::$allocatedJerseys[$teamKey])) {
                static::$allocatedJerseys[$teamKey] = array_values(
                    array_filter(
                        static::$allocatedJerseys[$teamKey],
                        fn (string $num) => $num !== (string) $player->jersey_number
                    )
                );
            }
        });
    }

    /**
     * Resolve a unique key representing the player's basketball team.
     */
    protected function resolveTeamKey(Player $player): ?string
    {
        if ($player->basketball_team_id) {
            return (string) $player->basketball_team_id;
        }

        if ($player->relationLoaded('basketballTeam') && $player->basketballTeam) {
            return (string) ($player->basketballTeam->id ?: spl_object_id($player->basketballTeam));
        }

        return null;
    }

    /**
     * Find an available jersey number (0-99) for the given player's team.
     *
     * @throws OverflowException if all numbers (0-99) are already in use.
     */
    protected function allocateJerseyNumber(Player $player, ?string $teamKey): string
    {
        $usedJerseys = [];

        // Check active jersey numbers from database if team is persisted
        if ($player->basketball_team_id) {
            $usedJerseys = Player::where('basketball_team_id', $player->basketball_team_id)
                ->whereNull('deleted_at')
                ->pluck('jersey_number')
                ->all();
        }

        // Merge with in-memory allocated jerseys for this batch/team
        if ($teamKey !== null && isset(static::$allocatedJerseys[$teamKey])) {
            $usedJerseys = array_unique(array_merge($usedJerseys, static::$allocatedJerseys[$teamKey]));
        }

        // Determine all available candidates from 0 to 99
        $available = [];
        for ($i = 0; $i <= 99; $i++) {
            $candidate = (string) $i;
            if (! in_array($candidate, $usedJerseys, true)) {
                $available[] = $candidate;
            }
        }

        if (empty($available)) {
            $teamIdentifier = $player->basketball_team_id ?: ($teamKey ?: 'unknown');
            throw new OverflowException("No available jersey numbers (0-99) left for basketball team [ID: {$teamIdentifier}].");
        }

        return fake()->randomElement($available);
    }

    /**
     * Reset the in-memory jersey allocation tracking.
     */
    public static function resetAllocations(): void
    {
        static::$allocatedJerseys = [];
    }

    /**
     * Indicate that the player is captain.
     */
    public function captain(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_captain' => true,
        ]);
    }

    /**
     * Indicate that the player is not a captain.
     */
    public function nonCaptain(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_captain' => false,
        ]);
    }
}
