<?php

namespace Database\Factories;

use App\Enums\TournamentStatus;
use App\Models\Tournament;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Tournament>
 */
class TournamentFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<Tournament>
     */
    protected $model = Tournament::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startDate = fake()->dateTimeBetween('now', '+2 months');
        $endDate = fake()->dateTimeBetween($startDate, (clone $startDate)->modify('+3 days'));

        return [
            'created_by' => User::factory(),
            'team_id' => fn (array $attributes): ?int => isset($attributes['created_by'])
                ? User::query()->whereKey($attributes['created_by'])->value('current_team_id')
                : null,
            'name' => fake()->city().' 3x3 '.fake()->randomElement(['Open', 'Championship', 'Cup', 'Invitational', 'Challenge']),
            'description' => fake()->optional()->sentence(),
            'start_date' => $startDate->format('Y-m-d'),
            'end_date' => $endDate->format('Y-m-d'),
            'venue' => fake()->company().' Arena',
            'city' => fake()->city(),
            'country' => fake()->country(),
            'status' => TournamentStatus::Draft,
        ];
    }

    /**
     * Indicate that the tournament is in draft status.
     */
    public function draft(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => TournamentStatus::Draft,
        ]);
    }

    /**
     * Indicate that the tournament is ongoing.
     */
    public function ongoing(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => TournamentStatus::Ongoing,
        ]);
    }

    /**
     * Indicate that the tournament is completed.
     */
    public function completed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => TournamentStatus::Completed,
        ]);
    }

    /**
     * Indicate that the tournament is archived.
     */
    public function archived(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => TournamentStatus::Archived,
        ]);
    }
}
