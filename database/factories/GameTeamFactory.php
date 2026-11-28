<?php

namespace Database\Factories;

use App\Models\BasketballTeam;
use App\Models\Game;
use App\Models\GameTeam;
use Illuminate\Database\Eloquent\Factories\Factory;
use OverflowException;

/**
 * @extends Factory<GameTeam>
 */
class GameTeamFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<GameTeam>
     */
    protected $model = GameTeam::class;

    /**
     * In-memory registry of allocated sides ('A' or 'B') per game.
     *
     * @var array<string, list<string>>
     */
    protected static array $allocatedSides = [];

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'game_id' => Game::factory(),
            'basketball_team_id' => null,
            'side' => null,
            'team_name_snapshot' => null,
            'short_name_snapshot' => null,
            'team_color_snapshot' => null,
            'secondary_color_snapshot' => null,
            'logo_snapshot' => null,
            'coach_name_snapshot' => null,
            'final_score' => 0,
        ];
    }

    /**
     * Configure the model factory to allocate sides (A/B) and populate snapshots.
     */
    public function configure(): static
    {
        return $this->afterMaking(function (GameTeam $gameTeam): void {
            $gameKey = $this->resolveGameKey($gameTeam);

            if ($gameTeam->side !== null) {
                $usedSides = $this->getUsedSides($gameTeam, $gameKey);

                if (in_array($gameTeam->side, $usedSides, true)) {
                    $gameIdentifier = $gameTeam->game_id ?: 'unknown';
                    throw new OverflowException("Side {$gameTeam->side} is already allocated for game [ID: {$gameIdentifier}].");
                }

                if ($gameKey !== null) {
                    static::$allocatedSides[$gameKey][] = $gameTeam->side;
                }
            } else {
                $allocatedSide = $this->allocateSide($gameTeam, $gameKey);
                $gameTeam->side = $allocatedSide;

                if ($gameKey !== null) {
                    static::$allocatedSides[$gameKey][] = $allocatedSide;
                }
            }

            $this->populateSnapshots($gameTeam);
        })->afterCreating(function (GameTeam $gameTeam): void {
            $gameKey = $this->resolveGameKey($gameTeam);

            if ($gameKey !== null && isset(static::$allocatedSides[$gameKey])) {
                static::$allocatedSides[$gameKey] = array_values(
                    array_filter(
                        static::$allocatedSides[$gameKey],
                        fn (string $side): bool => $side !== $gameTeam->side
                    )
                );
            }
        });
    }

    /**
     * Resolve a unique key representing the game team's parent game.
     */
    protected function resolveGameKey(GameTeam $gameTeam): ?string
    {
        if ($gameTeam->game_id) {
            return (string) $gameTeam->game_id;
        }

        return null;
    }

    /**
     * Get all sides already allocated in the database or in-memory registry for this game.
     *
     * @return list<string>
     */
    protected function getUsedSides(GameTeam $gameTeam, ?string $gameKey): array
    {
        $usedSides = [];

        if ($gameTeam->game_id) {
            $usedSides = GameTeam::where('game_id', $gameTeam->game_id)
                ->pluck('side')
                ->all();
        }

        if ($gameKey !== null && isset(static::$allocatedSides[$gameKey])) {
            $usedSides = array_values(array_unique(array_merge($usedSides, static::$allocatedSides[$gameKey])));
        }

        return $usedSides;
    }

    /**
     * Allocate an available side ('A' then 'B') for the given game.
     *
     * @throws OverflowException if both sides (A and B) are already in use for the game.
     */
    protected function allocateSide(GameTeam $gameTeam, ?string $gameKey): string
    {
        $usedSides = $this->getUsedSides($gameTeam, $gameKey);

        foreach (['A', 'B'] as $candidate) {
            if (! in_array($candidate, $usedSides, true)) {
                return $candidate;
            }
        }

        $gameIdentifier = $gameTeam->game_id ?: 'unknown';
        throw new OverflowException("Both sides (A and B) are already allocated for game [ID: {$gameIdentifier}].");
    }

    /**
     * Populate snapshot columns from master BasketballTeam or temporary defaults,
     * preserving any explicitly provided snapshot values.
     */
    protected function populateSnapshots(GameTeam $gameTeam): void
    {
        if ($gameTeam->basketball_team_id !== null) {
            $team = $gameTeam->relationLoaded('basketballTeam') && $gameTeam->basketballTeam
                ? $gameTeam->basketballTeam
                : BasketballTeam::find($gameTeam->basketball_team_id);

            if ($team !== null) {
                $gameTeam->team_name_snapshot ??= $team->name;
                $gameTeam->short_name_snapshot ??= $team->short_name;
                $gameTeam->team_color_snapshot ??= $team->primary_color;
                $gameTeam->secondary_color_snapshot ??= $team->secondary_color;
                $gameTeam->logo_snapshot ??= $team->logo;

                return;
            }
        }

        $name = $gameTeam->team_name_snapshot ?? fake()->city().' '.fake()->randomElement(['Ballers', 'Warriors', 'Knights', 'Dragons', 'Hawks', 'Tigers']);
        $gameTeam->team_name_snapshot = $name;
        $gameTeam->short_name_snapshot ??= strtoupper(substr((string) preg_replace('/[^A-Za-z]/', '', $name), 0, 3));
        $gameTeam->team_color_snapshot ??= '#1E40AF';
    }

    /**
     * Reset the in-memory side allocation tracking.
     */
    public static function resetAllocations(): void
    {
        static::$allocatedSides = [];
    }

    /**
     * Indicate that the game team is Side A.
     */
    public function sideA(): static
    {
        return $this->state(fn (array $attributes): array => [
            'side' => 'A',
        ]);
    }

    /**
     * Indicate that the game team is Side B.
     */
    public function sideB(): static
    {
        return $this->state(fn (array $attributes): array => [
            'side' => 'B',
        ]);
    }

    /**
     * Indicate that the game team is a temporary / ad-hoc team.
     */
    public function temporary(): static
    {
        return $this->state(fn (array $attributes): array => [
            'basketball_team_id' => null,
        ]);
    }

    /**
     * Link the game team to a master BasketballTeam (snapshots are synced in afterMaking).
     */
    public function fromBasketballTeam(BasketballTeam $team): static
    {
        return $this->state(fn (array $attributes): array => [
            'basketball_team_id' => $team->id,
        ]);
    }
}
