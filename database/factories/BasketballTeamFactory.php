<?php

namespace Database\Factories;

use App\Models\BasketballTeam;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BasketballTeam>
 */
class BasketballTeamFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<BasketballTeam>
     */
    protected $model = BasketballTeam::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->city().' '.fake()->randomElement(['Ballers', 'Warriors', 'Knights', 'Dragons', 'Hawks', 'Tigers', 'Titans']);
        $shortName = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $name), 0, 3));

        return [
            'user_id' => User::factory(),
            'name' => $name,
            'short_name' => $shortName,
            'primary_color' => fake()->hexColor(),
            'secondary_color' => fake()->hexColor(),
            'logo' => null,
        ];
    }
}
