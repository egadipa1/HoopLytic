<?php

namespace Database\Factories;

use App\Models\GamePlayer;
use App\Models\GameTeam;
use App\Models\Player;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;
use OverflowException;

/**
 * @extends Factory<GamePlayer>
 */
class GamePlayerFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<GamePlayer>
     */
    protected $model = GamePlayer::class;

    /**
     * In-memory registry of allocated jersey numbers per game team.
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
            'game_team_id' => null,
            'player_id' => null,
            'player_name_snapshot' => null,
            'jersey_number_snapshot' => null,
            'photo_snapshot' => null,
            'position_snapshot' => null,
            'is_captain' => null,
            'is_starter' => false,
            'is_active' => true,
        ];
    }

    /**
     * Configure the model factory to resolve parent GameTeam, copy master Player snapshots,
     * and allocate unique jersey numbers per GameTeam.
     */
    public function configure(): static
    {
        return $this->afterMaking(function (GamePlayer $gamePlayer): void {
            $player = $this->resolveMasterPlayer($gamePlayer);

            if ($gamePlayer->game_team_id === null) {
                $gameTeam = $player?->basketballTeam
                    ? GameTeam::factory()->fromBasketballTeam($player->basketballTeam)->create()
                    : GameTeam::factory()->create();

                $gamePlayer->game_team_id = $gameTeam->id;
            }

            $this->populateSnapshots($gamePlayer, $player);

            $teamKey = $this->resolveTeamKey($gamePlayer);

            if ($gamePlayer->jersey_number_snapshot !== null) {
                $jersey = (string) $gamePlayer->jersey_number_snapshot;
                $usedJerseys = $this->getUsedJerseys($gamePlayer, $teamKey);

                if (in_array($jersey, $usedJerseys, true)) {
                    $teamIdentifier = $gamePlayer->game_team_id ?: 'unknown';
                    throw new OverflowException("Jersey number {$jersey} is already allocated for game team [ID: {$teamIdentifier}].");
                }

                $gamePlayer->jersey_number_snapshot = $jersey;

                if ($teamKey !== null) {
                    static::$allocatedJerseys[$teamKey][] = $jersey;
                }
            } else {
                $allocatedNumber = $this->allocateJerseyNumber($gamePlayer, $teamKey);
                $gamePlayer->jersey_number_snapshot = $allocatedNumber;

                if ($teamKey !== null) {
                    static::$allocatedJerseys[$teamKey][] = $allocatedNumber;
                }
            }
        })->afterCreating(function (GamePlayer $gamePlayer): void {
            $teamKey = $this->resolveTeamKey($gamePlayer);

            if ($teamKey !== null && isset(static::$allocatedJerseys[$teamKey])) {
                static::$allocatedJerseys[$teamKey] = array_values(
                    array_filter(
                        static::$allocatedJerseys[$teamKey],
                        fn (string $num): bool => $num !== (string) $gamePlayer->jersey_number_snapshot
                    )
                );
            }
        });
    }

    /**
     * Resolve the linked master Player model if player_id is set.
     */
    protected function resolveMasterPlayer(GamePlayer $gamePlayer): ?Player
    {
        if ($gamePlayer->player_id === null) {
            return null;
        }

        if ($gamePlayer->relationLoaded('player') && $gamePlayer->player) {
            return $gamePlayer->player;
        }

        return Player::with('basketballTeam')->find($gamePlayer->player_id);
    }

    /**
     * Populate snapshot columns from master Player or temporary defaults,
     * preserving any explicitly provided snapshot values.
     */
    protected function populateSnapshots(GamePlayer $gamePlayer, ?Player $player): void
    {
        if ($player !== null) {
            $gamePlayer->player_name_snapshot ??= $player->name;
            $gamePlayer->jersey_number_snapshot ??= $player->jersey_number;
            $gamePlayer->photo_snapshot ??= $player->photo;
            $gamePlayer->position_snapshot ??= $player->position;
            $gamePlayer->is_captain ??= $player->is_captain;

            return;
        }

        $gamePlayer->player_name_snapshot ??= fake()->name();
        $gamePlayer->position_snapshot ??= fake()->randomElement(['Guard', 'Forward', 'Center', null]);
        $gamePlayer->is_captain ??= false;
    }

    /**
     * Resolve a unique key representing the game player's parent game team.
     */
    protected function resolveTeamKey(GamePlayer $gamePlayer): ?string
    {
        if ($gamePlayer->game_team_id) {
            return (string) $gamePlayer->game_team_id;
        }

        return null;
    }

    /**
     * Get all jersey numbers already allocated in the database or in-memory registry for this game team.
     *
     * @return list<string>
     */
    protected function getUsedJerseys(GamePlayer $gamePlayer, ?string $teamKey): array
    {
        $usedJerseys = [];

        if ($gamePlayer->game_team_id) {
            $usedJerseys = GamePlayer::where('game_team_id', $gamePlayer->game_team_id)
                ->pluck('jersey_number_snapshot')
                ->all();
        }

        if ($teamKey !== null && isset(static::$allocatedJerseys[$teamKey])) {
            $usedJerseys = array_values(array_unique(array_merge($usedJerseys, static::$allocatedJerseys[$teamKey])));
        }

        return $usedJerseys;
    }

    /**
     * Allocate an available jersey number (0-99) for the given game team.
     *
     * @throws OverflowException if all numbers (0-99) are already in use for the game team.
     */
    protected function allocateJerseyNumber(GamePlayer $gamePlayer, ?string $teamKey): string
    {
        $usedJerseys = $this->getUsedJerseys($gamePlayer, $teamKey);

        $available = [];
        for ($i = 0; $i <= 99; $i++) {
            $candidate = (string) $i;
            if (! in_array($candidate, $usedJerseys, true)) {
                $available[] = $candidate;
            }
        }

        if (empty($available)) {
            $teamIdentifier = $gamePlayer->game_team_id ?: 'unknown';
            throw new OverflowException("No available jersey numbers (0-99) left for game team [ID: {$teamIdentifier}].");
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
     * Define the parent model relationship for the factory.
     *
     * @param  Factory<Model>|Model  $factory
     *
     * @throws InvalidArgumentException if an unsaved GameTeam model is passed.
     */
    public function for($factory, $relationship = null): static
    {
        $resolvedRelationship = $relationship ?? Str::camel(class_basename(
            $factory instanceof Factory ? $factory->modelName() : $factory
        ));

        if ($resolvedRelationship === 'gameTeam' && $factory instanceof Model && (! $factory->exists || $factory->getKey() === null)) {
            throw new InvalidArgumentException('GamePlayerFactory::for() requires a persisted GameTeam model with a valid id.');
        }

        return parent::for($factory, $relationship);
    }

    /**
     * Indicate that the game player is a starter.
     */
    public function starter(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_starter' => true,
        ]);
    }

    /**
     * Indicate that the game player is team captain.
     */
    public function captain(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_captain' => true,
        ]);
    }

    /**
     * Indicate that the game player is inactive.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
        ]);
    }

    /**
     * Indicate that the game player is a temporary / ad-hoc player.
     */
    public function temporary(): static
    {
        return $this->state(fn (array $attributes): array => [
            'player_id' => null,
        ]);
    }

    /**
     * Link the game player to a master Player (snapshots are synced in afterMaking).
     */
    public function fromPlayer(Player $player): static
    {
        return $this->state(fn (array $attributes): array => [
            'player_id' => $player->id,
        ]);
    }
}
