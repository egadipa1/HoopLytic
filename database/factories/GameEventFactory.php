<?php

namespace Database\Factories;

use App\Enums\EventRole;
use App\Enums\EventType;
use App\Models\GameEvent;
use App\Models\GamePlay;
use App\Models\GamePlayer;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * @extends Factory<GameEvent>
 */
class GameEventFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<GameEvent>
     */
    protected $model = GameEvent::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'play_id' => GamePlay::factory(),
            'game_team_id' => null,
            'game_player_id' => null,
            'event_role' => EventRole::Primary,
            'event_type' => EventType::Made,
            'event_subtype' => 'Jump Shot',
            'related_game_player_id' => null,
            'shot_value' => 1,
            'points_awarded' => 1,
            'result' => 'MADE',
            'court_x' => null,
            'court_y' => null,
            'sequence_number' => 1,
            'metadata' => null,
            'created_at' => now(),
            'voided_at' => null,
            'correction_reason' => null,
        ];
    }

    /**
     * Configure the model factory to align game_team_id from game_player_id
     * when GamePlayer is provided without an explicit GameTeam.
     */
    public function configure(): static
    {
        return $this->afterMaking(function (GameEvent $event): void {
            if ($event->game_player_id !== null && $event->game_team_id === null) {
                $gamePlayer = $event->relationLoaded('gamePlayer') && $event->gamePlayer
                    ? $event->gamePlayer
                    : GamePlayer::find($event->game_player_id);

                $event->game_team_id = $gamePlayer?->game_team_id;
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
            in_array($resolvedRelationship, ['gamePlay', 'gameTeam', 'gamePlayer', 'relatedGamePlayer'], true)
            && $factory instanceof Model
            && (! $factory->exists || $factory->getKey() === null)
        ) {
            throw new InvalidArgumentException("GameEventFactory::for() requires a persisted {$resolvedRelationship} model with a valid id.");
        }

        return parent::for($factory, $relationship);
    }

    /**
     * Indicate a PRIMARY made shot event.
     */
    public function made(int $shotValue = 1, ?string $subtype = 'Jump Shot'): static
    {
        return $this->state(fn (array $attributes): array => [
            'event_role' => EventRole::Primary,
            'event_type' => EventType::Made,
            'event_subtype' => $subtype,
            'shot_value' => $shotValue,
            'points_awarded' => $shotValue,
            'result' => 'MADE',
        ]);
    }

    /**
     * Indicate a PRIMARY missed shot event.
     */
    public function missed(int $shotValue = 1, ?string $subtype = 'Jump Shot'): static
    {
        return $this->state(fn (array $attributes): array => [
            'event_role' => EventRole::Primary,
            'event_type' => EventType::Missed,
            'event_subtype' => $subtype,
            'shot_value' => $shotValue,
            'points_awarded' => 0,
            'result' => 'MISSED',
        ]);
    }

    /**
     * Indicate a PRIMARY foul event.
     */
    public function foul(?string $subtype = 'Personal Foul'): static
    {
        return $this->state(fn (array $attributes): array => [
            'event_role' => EventRole::Primary,
            'event_type' => EventType::Foul,
            'event_subtype' => $subtype,
            'shot_value' => null,
            'points_awarded' => 0,
            'result' => null,
        ]);
    }

    /**
     * Indicate a PRIMARY turnover event.
     */
    public function turnover(?string $subtype = 'Bad Pass'): static
    {
        return $this->state(fn (array $attributes): array => [
            'event_role' => EventRole::Primary,
            'event_type' => EventType::Turnover,
            'event_subtype' => $subtype,
            'shot_value' => null,
            'points_awarded' => 0,
            'result' => null,
        ]);
    }

    /**
     * Indicate an ASSIST related event.
     */
    public function assist(): static
    {
        return $this->state(fn (array $attributes): array => [
            'event_role' => EventRole::Assist,
            'event_type' => null,
            'event_subtype' => null,
            'shot_value' => null,
            'points_awarded' => 0,
            'result' => null,
        ]);
    }

    /**
     * Indicate a REBOUND related event.
     */
    public function rebound(?string $subtype = 'Defensive Rebound'): static
    {
        return $this->state(fn (array $attributes): array => [
            'event_role' => EventRole::Rebound,
            'event_type' => null,
            'event_subtype' => $subtype,
            'shot_value' => null,
            'points_awarded' => 0,
            'result' => null,
        ]);
    }

    /**
     * Indicate a STEAL related event.
     */
    public function steal(): static
    {
        return $this->state(fn (array $attributes): array => [
            'event_role' => EventRole::Steal,
            'event_type' => null,
            'event_subtype' => null,
            'shot_value' => null,
            'points_awarded' => 0,
            'result' => null,
        ]);
    }

    /**
     * Indicate a FOUL_DRAWN related event.
     */
    public function foulDrawn(): static
    {
        return $this->state(fn (array $attributes): array => [
            'event_role' => EventRole::FoulDrawn,
            'event_type' => null,
            'event_subtype' => null,
            'shot_value' => null,
            'points_awarded' => 0,
            'result' => null,
        ]);
    }

    /**
     * Indicate a FREE_THROW related event.
     */
    public function freeThrow(bool $made = true): static
    {
        return $this->state(fn (array $attributes): array => [
            'event_role' => EventRole::FreeThrow,
            'event_type' => null,
            'event_subtype' => $made ? 'Free Throw Made' : 'Free Throw Missed',
            'shot_value' => 1,
            'points_awarded' => $made ? 1 : 0,
            'result' => $made ? 'MADE' : 'MISSED',
        ]);
    }

    /**
     * Indicate an OTHER_DETAIL related event.
     */
    public function otherDetail(): static
    {
        return $this->state(fn (array $attributes): array => [
            'event_role' => EventRole::OtherDetail,
            'event_type' => null,
            'event_subtype' => null,
            'shot_value' => null,
            'points_awarded' => 0,
            'result' => null,
        ]);
    }

    /**
     * Indicate that the event has been voided / corrected.
     */
    public function voided(?string $reason = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'voided_at' => now(),
            'correction_reason' => $reason ?? 'Corrected by operator',
        ]);
    }

    /**
     * Indicate that the event is active (not voided).
     */
    public function active(): static
    {
        return $this->state(fn (array $attributes): array => [
            'voided_at' => null,
            'correction_reason' => null,
        ]);
    }

    /**
     * Set shot coordinates within the 0-100 normalized court space.
     */
    public function withCoordinates(float $x, float $y): static
    {
        return $this->state(fn (array $attributes): array => [
            'court_x' => $x,
            'court_y' => $y,
        ]);
    }
}
