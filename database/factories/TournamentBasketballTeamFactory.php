<?php

namespace Database\Factories;

use App\Models\BasketballTeam;
use App\Models\Tournament;
use App\Models\TournamentBasketballTeam;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TournamentBasketballTeam>
 */
class TournamentBasketballTeamFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<TournamentBasketballTeam>
     */
    protected $model = TournamentBasketballTeam::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tournament_id' => null,
            'basketball_team_id' => null,
            'registered_at' => now(),
            'status' => 'ACTIVE',
        ];
    }

    /**
     * Configure the model factory to align tournament and team ownership
     * when one or both foreign keys are omitted.
     */
    public function configure(): static
    {
        return $this->afterMaking(function (TournamentBasketballTeam $registration): void {
            $hasTournament = $registration->tournament_id !== null;
            $hasTeam = $registration->basketball_team_id !== null;

            // Case D: Both foreign keys explicitly provided (supports same-owner and cross-owner fixtures).
            if ($hasTournament && $hasTeam) {
                return;
            }

            // Case B: Only tournament_id provided — align team owner to tournament creator.
            if ($hasTournament) {
                $ownerId = Tournament::whereKey($registration->tournament_id)->value('created_by');
                $team = ($ownerId !== null
                    ? BasketballTeam::factory()->state(['user_id' => $ownerId])
                    : BasketballTeam::factory()
                )->create();

                $registration->basketball_team_id = $team->id;

                return;
            }

            // Case C: Only basketball_team_id provided — align tournament creator to team owner.
            if ($hasTeam) {
                $ownerId = BasketballTeam::whereKey($registration->basketball_team_id)->value('user_id');
                $tournament = ($ownerId !== null
                    ? Tournament::factory()->state(['created_by' => $ownerId])
                    : Tournament::factory()
                )->create();

                $registration->tournament_id = $tournament->id;

                return;
            }

            // Case A: Neither provided — create tournament and team under the same owner.
            $tournament = Tournament::factory()->create();
            $team = BasketballTeam::factory()
                ->state(['user_id' => $tournament->created_by])
                ->create();

            $registration->tournament_id = $tournament->id;
            $registration->basketball_team_id = $team->id;
        });
    }

    /**
     * Indicate that the registration is active.
     */
    public function active(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => 'ACTIVE',
        ]);
    }
}
