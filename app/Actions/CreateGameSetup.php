<?php

namespace App\Actions;

use App\Actions\Concerns\HandlesGameSetupPayload;
use App\Enums\GameMode;
use App\Models\Game;
use App\Models\Team;
use App\Models\User;
use App\Services\PossessionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateGameSetup
{
    use HandlesGameSetupPayload;

    public function __construct(public PossessionService $possessionService) {}

    /**
     * Atomically create a new game setup with teams, roster snapshots, periods, and officials.
     *
     * @param  array<string, mixed>  $payload
     */
    public function execute(User $actor, array $payload, ?Team $workspace = null): Game
    {
        $this->validateGameConfigurationValues($payload);

        $workspace ??= $actor->currentTeam;

        if ($workspace === null || ! $actor->belongsToTeam($workspace)) {
            throw new AuthorizationException('You do not have an active workspace to create a game.');
        }

        $mode = $this->parseGameMode($payload['game_mode'] ?? GameMode::Regular);
        $status = $this->parseSetupStatus($payload['status'] ?? null);
        $tournamentId = isset($payload['tournament_id']) ? (int) $payload['tournament_id'] : null;

        return DB::transaction(function () use ($actor, $workspace, $payload, $mode, $status, $tournamentId): Game {
            $tournament = $this->resolveAndAuthorizeTournament($tournamentId, $mode, $actor->id, $workspace);

            $rawTeams = $payload['teams'] ?? [];

            if (! is_array($rawTeams)) {
                throw ValidationException::withMessages([
                    'teams' => 'Teams payload must be an array.',
                ]);
            }

            $normalizedTeams = $this->validateAndNormalizeTeams($rawTeams, $mode, $tournament, $actor->id, $workspace);

            $rawOfficials = $payload['officials'] ?? [];

            if (! is_array($rawOfficials)) {
                throw ValidationException::withMessages([
                    'officials' => 'Officials payload must be an array.',
                ]);
            }

            $normalizedOfficials = $this->validateAndNormalizeOfficials($rawOfficials, $actor->id, $workspace);

            $periodsCount = (int) ($payload['periods_count'] ?? 1);
            $periodDurationSeconds = (int) ($payload['period_duration_seconds'] ?? 600);

            $game = Game::create([
                'team_id' => $workspace->id,
                'created_by' => $actor->id,
                'tournament_id' => $tournament?->id,
                'game_number' => $payload['game_number'] ?? null,
                'competition_name' => $payload['competition_name'] ?? $tournament?->name,
                'scheduled_at' => $payload['scheduled_at'] ?? null,
                'venue' => $payload['venue'] ?? $tournament?->venue,
                'city' => $payload['city'] ?? $tournament?->city,
                'court' => $payload['court'] ?? null,
                'country' => $payload['country'] ?? $tournament?->country,
                'game_mode' => $mode,
                'periods_count' => $periodsCount,
                'period_duration_seconds' => $periodDurationSeconds,
                'target_score' => (int) ($payload['target_score'] ?? 21),
                'overtime_target_points' => (int) ($payload['overtime_target_points'] ?? 2),
                'is_overtime' => false,
                'timeout_limit' => (int) ($payload['timeout_limit'] ?? 1),
                'coach_enabled' => (bool) ($payload['coach_enabled'] ?? false),
                'status' => $status,
                'current_period_number' => 1,
                'clock_remaining_seconds' => $periodDurationSeconds,
                'clock_running' => false,
                'clock_updated_at' => null,
            ]);

            $teamA = $this->createGameTeamWithPlayers($game, $normalizedTeams['A']);
            $teamB = $this->createGameTeamWithPlayers($game, $normalizedTeams['B']);

            $this->syncRegulationPeriods($game);
            $this->replaceGameOfficials($game, $normalizedOfficials);

            $initialPossessionSide = isset($payload['initial_possession_side'])
                ? strtoupper(trim((string) $payload['initial_possession_side']))
                : null;

            if ($initialPossessionSide !== null) {
                if (! in_array($initialPossessionSide, ['A', 'B'], true)) {
                    throw ValidationException::withMessages([
                        'initial_possession_side' => 'Initial possession side must be A or B.',
                    ]);
                }

                $initialTeam = $initialPossessionSide === 'A' ? $teamA : $teamB;
                $firstPeriod = $game->gamePeriods()->where('period_number', 1)->first();

                $this->possessionService->setInitialPossession(
                    game: $game,
                    toTeam: $initialTeam,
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
        });
    }
}
