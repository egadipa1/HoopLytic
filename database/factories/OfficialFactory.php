<?php

namespace Database\Factories;

use App\Models\Official;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Official>
 */
class OfficialFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<Official>
     */
    protected $model = Official::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'team_id' => fn (array $attributes): ?int => isset($attributes['user_id'])
                ? User::query()->whereKey($attributes['user_id'])->value('current_team_id')
                : null,
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'country' => fake()->country(),
            'referee_level' => fake()->randomElement(['FIBA Level 1', 'FIBA Level 2', 'National Level', 'Regional Level', null]),
            'photo' => null,
        ];
    }
}
