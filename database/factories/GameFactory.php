<?php

namespace Database\Factories;

use App\Enums\GameMode;
use App\Enums\GameStatus;
use App\Models\Game;
use App\Models\Tournament;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Game>
 */
class GameFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<Game>
     */
    protected $model = Game::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'created_by' => User::factory(),
            'team_id' => fn (array $attributes): ?int => isset($attributes['created_by'])
                ? User::query()->whereKey($attributes['created_by'])->value('current_team_id')
                : null,
            'tournament_id' => null,
            'game_number' => null,
            'competition_name' => null,
            'scheduled_at' => null,
            'venue' => fake()->optional()->company().' Court',
            'city' => fake()->optional()->city(),
            'court' => null,
            'country' => fake()->optional()->country(),
            'game_mode' => GameMode::Regular,
            'periods_count' => 1,
            'period_duration_seconds' => 600,
            'target_score' => 21,
            'overtime_target_points' => 2,
            'is_overtime' => false,
            'timeout_limit' => 1,
            'coach_enabled' => false,
            'status' => GameStatus::Draft,
            'current_period_number' => 1,
            'clock_remaining_seconds' => 600,
            'clock_running' => false,
            'clock_updated_at' => null,
            'possession_game_team_id' => null,
            'started_at' => null,
            'finished_at' => null,
        ];
    }

    /**
     * Indicate that the game is a regular game.
     */
    public function regular(): static
    {
        return $this->state(fn (array $attributes): array => [
            'game_mode' => GameMode::Regular,
            'tournament_id' => null,
        ]);
    }

    /**
     * Indicate that the game is a tournament game.
     * When a Tournament is provided, the game's created_by is aligned
     * to the tournament creator unless created_by is explicitly overridden.
     */
    public function tournament(?Tournament $tournament = null): static
    {
        return $this->state(function (array $attributes) use ($tournament): array {
            if ($tournament !== null) {
                $state = [
                    'game_mode' => GameMode::Tournament,
                    'tournament_id' => $tournament->id,
                    'team_id' => $tournament->team_id,
                ];

                // Align created_by to tournament owner if not explicitly set
                if (! isset($attributes['created_by']) || $attributes['created_by'] instanceof Factory) {
                    $state['created_by'] = $tournament->created_by;
                }

                return $state;
            }

            // No tournament provided — create one and align the owner and workspace.
            return [
                'game_mode' => GameMode::Tournament,
                'tournament_id' => function (array $attrs): int {
                    $tournament = Tournament::factory()
                        ->state([
                            'created_by' => $attrs['created_by'],
                            'team_id' => $attrs['team_id'] ?? null,
                        ])
                        ->create();

                    return $tournament->id;
                },
            ];
        });
    }

    /**
     * Indicate that the game is in draft status.
     */
    public function draft(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => GameStatus::Draft,
        ]);
    }

    /**
     * Indicate that the game is ready.
     */
    public function ready(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => GameStatus::Ready,
        ]);
    }

    /**
     * Indicate that the game is live.
     */
    public function live(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => GameStatus::Live,
            'started_at' => now(),
        ]);
    }

    /**
     * Indicate that the game is paused.
     */
    public function paused(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => GameStatus::Paused,
            'started_at' => $attributes['started_at'] ?? now(),
        ]);
    }

    /**
     * Indicate that the game is finished.
     */
    public function finished(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => GameStatus::Finished,
            'started_at' => $attributes['started_at'] ?? now()->subMinutes(15),
            'finished_at' => now(),
        ]);
    }

    /**
     * Indicate that the game is cancelled.
     */
    public function cancelled(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => GameStatus::Cancelled,
        ]);
    }
}
