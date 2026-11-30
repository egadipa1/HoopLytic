<?php

namespace App\Actions;

use App\Actions\Concerns\HandlesGameSetupPayload;
use App\Enums\GameStatus;
use App\Enums\PossessionChangeSource;
use App\Models\Game;
use App\Models\GameEvent;
use App\Models\GamePossessionChange;
use App\Models\GameTeam;
use App\Models\Team;
use App\Models\User;
use App\Services\PossessionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateGameSetup
{
    use HandlesGameSetupPayload;

    public function __construct(public PossessionService $possessionService) {}

    /**
     * Update game setup configuration before start, while strictly protecting
     * historical snapshots and used identities after the game has started.
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function execute(Game $game, User $actor, array $payload, ?Team $workspace = null): Game
    {
        $this->validateGameConfigurationValues($payload);

        return DB::transaction(function () use ($game, $actor, $payload, $workspace): Game {
            $lockedGame = Game::query()
                ->with('team')
                ->whereKey($game->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($workspace !== null && $lockedGame->team_id !== null && $lockedGame->team_id !== $workspace->id) {
                throw new AuthorizationException('You are not authorized to edit this game in the active workspace.');
            }

            $authorized = $lockedGame->team !== null
                ? $actor->belongsToTeam($lockedGame->team)
                : $lockedGame->created_by === $actor->id;

            if (! $authorized) {
                throw new AuthorizationException('You are not authorized to edit this game.');
            }

            if (in_array($lockedGame->status, [GameStatus::Finished, GameStatus::Cancelled], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Finished or cancelled games cannot be modified.',
                ]);
            }

            $hasStarted = in_array($lockedGame->status, [GameStatus::Live, GameStatus::Paused], true)
                || $lockedGame->started_at !== null
                || $lockedGame->gamePlays()->exists();

            if ($hasStarted) {
                return $this->updateSafeMetadataOnly($lockedGame, $payload);
            }

            return $this->updatePreStartSetup($lockedGame, $actor, $payload, $workspace ?? $lockedGame->team ?? $actor->currentTeam);
        });
    }

    /**
     * Apply full setup updates while the game is still in DRAFT or READY status.
     *
     * @param  array<string, mixed>  $payload
     */
    private function updatePreStartSetup(Game $game, User $actor, array $payload, ?Team $workspace = null): Game
    {
        $mode = array_key_exists('game_mode', $payload)
            ? $this->parseGameMode($payload['game_mode'])
            : $game->game_mode;

        $tournamentId = array_key_exists('tournament_id', $payload)
            ? ($payload['tournament_id'] !== null ? (int) $payload['tournament_id'] : null)
            : $game->tournament_id;

        $tournament = $this->resolveAndAuthorizeTournament($tournamentId, $mode, $actor->id, $workspace);

        $status = array_key_exists('status', $payload)
            ? $this->parseSetupStatus($payload['status'], $game->status)
            : $game->status;

        if (array_key_exists('teams', $payload)) {
            if (! is_array($payload['teams'])) {
                throw ValidationException::withMessages([
                    'teams' => 'Teams payload must be an array.',
                ]);
            }

            $this->ensureNoRecordedGameEvents($game);

            $normalizedTeams = $this->validateAndNormalizeTeams($payload['teams'], $mode, $tournament, $actor->id, $workspace);

            $game->possession_game_team_id = null;
            $game->save();

            GamePossessionChange::query()
                ->where('game_id', $game->id)
                ->where('change_source', PossessionChangeSource::Initial->value)
                ->delete();

            GameTeam::query()->where('game_id', $game->id)->delete();

            $this->createGameTeamWithPlayers($game, $normalizedTeams['A']);
            $this->createGameTeamWithPlayers($game, $normalizedTeams['B']);
        } elseif ($mode !== $game->game_mode || $tournament?->id !== $game->tournament_id) {
            throw ValidationException::withMessages([
                'teams' => 'Teams must be re-validated when changing game mode or tournament.',
            ]);
        }

        if (array_key_exists('officials', $payload)) {
            if (! is_array($payload['officials'])) {
                throw ValidationException::withMessages([
                    'officials' => 'Officials payload must be an array.',
                ]);
            }

            $normalizedOfficials = $this->validateAndNormalizeOfficials($payload['officials'], $actor->id, $workspace);
            $this->replaceGameOfficials($game, $normalizedOfficials);
        }

        $periodsCount = array_key_exists('periods_count', $payload)
            ? (int) $payload['periods_count']
            : $game->periods_count;

        $periodDurationSeconds = array_key_exists('period_duration_seconds', $payload)
            ? (int) $payload['period_duration_seconds']
            : $game->period_duration_seconds;

        $game->fill([
            'tournament_id' => $tournament?->id,
            'game_mode' => $mode,
            'status' => $status,
            'game_number' => array_key_exists('game_number', $payload) ? $payload['game_number'] : $game->game_number,
            'competition_name' => array_key_exists('competition_name', $payload) ? $payload['competition_name'] : $game->competition_name,
            'scheduled_at' => array_key_exists('scheduled_at', $payload) ? $payload['scheduled_at'] : $game->scheduled_at,
            'venue' => array_key_exists('venue', $payload) ? $payload['venue'] : $game->venue,
            'city' => array_key_exists('city', $payload) ? $payload['city'] : $game->city,
            'court' => array_key_exists('court', $payload) ? $payload['court'] : $game->court,
            'country' => array_key_exists('country', $payload) ? $payload['country'] : $game->country,
            'periods_count' => $periodsCount,
            'period_duration_seconds' => $periodDurationSeconds,
            'target_score' => array_key_exists('target_score', $payload) ? (int) $payload['target_score'] : $game->target_score,
            'overtime_target_points' => array_key_exists('overtime_target_points', $payload) ? (int) $payload['overtime_target_points'] : $game->overtime_target_points,
            'timeout_limit' => array_key_exists('timeout_limit', $payload) ? (int) $payload['timeout_limit'] : $game->timeout_limit,
            'coach_enabled' => array_key_exists('coach_enabled', $payload) ? (bool) $payload['coach_enabled'] : $game->coach_enabled,
            'clock_remaining_seconds' => $periodDurationSeconds,
        ]);
        $game->save();

        $this->syncRegulationPeriods($game);

        if (array_key_exists('initial_possession_side', $payload) && $payload['initial_possession_side'] !== null) {
            $side = strtoupper(trim((string) $payload['initial_possession_side']));

            if (! in_array($side, ['A', 'B'], true)) {
                throw ValidationException::withMessages([
                    'initial_possession_side' => 'Initial possession side must be A or B.',
                ]);
            }

            $team = GameTeam::query()
                ->where('game_id', $game->id)
                ->where('side', $side)
                ->firstOrFail();

            $firstPeriod = $game->gamePeriods()->where('period_number', 1)->first();

            GamePossessionChange::query()
                ->where('game_id', $game->id)
                ->where('change_source', PossessionChangeSource::Initial->value)
                ->delete();

            $game->possession_game_team_id = null;
            $game->save();

            $this->possessionService->setInitialPossession(
                game: $game,
                toTeam: $team,
                actorUserId: $actor->id,
                reason: 'Initial game possession',
                period: $firstPeriod,
                clockSeconds: $game->clock_remaining_seconds,
            );
        }

        return $game->fresh([
            'tournament',
            'gameTeams.gamePlayers',
            'gamePeriods',
            'gameOfficials',
            'possessionGameTeam',
        ]);
    }

    /**
     * Allow only non-historical metadata edits once the game has started,
     * rejecting any attempt to mutate snapshots, rules, periods, teams, or players.
     *
     * @param  array<string, mixed>  $payload
     */
    private function updateSafeMetadataOnly(Game $game, array $payload): Game
    {
        $protectedFields = [
            'game_mode',
            'tournament_id',
            'periods_count',
            'period_duration_seconds',
            'target_score',
            'overtime_target_points',
            'status',
            'teams',
            'officials',
            'initial_possession_side',
        ];

        foreach ($protectedFields as $field) {
            if (array_key_exists($field, $payload)) {
                throw ValidationException::withMessages([
                    $field => "Cannot modify {$field} after the game has started.",
                ]);
            }
        }

        $game->fill([
            'game_number' => array_key_exists('game_number', $payload) ? $payload['game_number'] : $game->game_number,
            'competition_name' => array_key_exists('competition_name', $payload) ? $payload['competition_name'] : $game->competition_name,
            'scheduled_at' => array_key_exists('scheduled_at', $payload) ? $payload['scheduled_at'] : $game->scheduled_at,
            'venue' => array_key_exists('venue', $payload) ? $payload['venue'] : $game->venue,
            'city' => array_key_exists('city', $payload) ? $payload['city'] : $game->city,
            'court' => array_key_exists('court', $payload) ? $payload['court'] : $game->court,
            'country' => array_key_exists('country', $payload) ? $payload['country'] : $game->country,
        ]);
        $game->save();

        return $game->fresh([
            'tournament',
            'gameTeams.gamePlayers',
            'gamePeriods',
            'gameOfficials',
            'possessionGameTeam',
        ]);
    }

    /**
     * Guard against deleting or replacing teams/players if any GameEvents exist.
     */
    private function ensureNoRecordedGameEvents(Game $game): void
    {
        $hasEvents = GameEvent::query()
            ->whereHas('gamePlay', fn ($query) => $query->where('game_id', $game->id))
            ->exists();

        if ($hasEvents) {
            throw ValidationException::withMessages([
                'teams' => 'Cannot alter teams or players that already have recorded game events.',
            ]);
        }
    }
}
