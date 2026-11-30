<?php

namespace App\Actions\Concerns;

use App\Enums\GameMode;
use App\Enums\GameStatus;
use App\Enums\PeriodStatus;
use App\Enums\PeriodType;
use App\Models\BasketballTeam;
use App\Models\Game;
use App\Models\GameOfficial;
use App\Models\GamePeriod;
use App\Models\GamePlayer;
use App\Models\GameTeam;
use App\Models\Official;
use App\Models\Player;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\TournamentBasketballTeam;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

trait HandlesGameSetupPayload
{
    /**
     * Canonical roles allowed for game officials.
     *
     * @var array<string, string>
     */
    private const array OFFICIAL_ROLE_MAP = [
        'crew chief' => 'Crew Chief',
        'umpire' => 'Umpire',
        'referee' => 'Referee',
        'game commissioner' => 'Game Commissioner',
        'chair' => 'Chair',
    ];

    /**
     * Parse and validate the game mode.
     */
    protected function parseGameMode(mixed $value): GameMode
    {
        if ($value instanceof GameMode) {
            return $value;
        }

        $mode = is_string($value) ? GameMode::tryFrom(strtoupper(trim($value))) : null;

        if ($mode === null) {
            throw ValidationException::withMessages([
                'game_mode' => 'Invalid game mode. Must be REGULAR or TOURNAMENT.',
            ]);
        }

        return $mode;
    }

    /**
     * Parse and validate setup status (only DRAFT or READY allowed during setup).
     */
    protected function parseSetupStatus(mixed $value, GameStatus $default = GameStatus::Ready): GameStatus
    {
        if ($value === null) {
            return $default;
        }

        $status = $value instanceof GameStatus
            ? $value
            : (is_string($value) ? GameStatus::tryFrom(strtoupper(trim($value))) : null);

        if (! in_array($status, [GameStatus::Draft, GameStatus::Ready], true)) {
            throw ValidationException::withMessages([
                'status' => 'Game setup status can only be DRAFT or READY.',
            ]);
        }

        return $status;
    }

    /**
     * Validate and authorize the tournament for the given game mode.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    protected function resolveAndAuthorizeTournament(
        ?int $tournamentId,
        GameMode $mode,
        int $actorUserId,
        ?Team $workspace = null,
    ): ?Tournament {
        if ($mode === GameMode::Regular) {
            if ($tournamentId !== null) {
                throw ValidationException::withMessages([
                    'tournament_id' => 'Regular games cannot be linked to a tournament.',
                ]);
            }

            return null;
        }

        if ($tournamentId === null) {
            throw ValidationException::withMessages([
                'tournament_id' => 'Tournament games must be linked to a tournament.',
            ]);
        }

        $tournament = Tournament::query()->with('team')->find($tournamentId);

        if ($tournament === null) {
            throw ValidationException::withMessages([
                'tournament_id' => 'The selected tournament does not exist.',
            ]);
        }

        $actor = User::query()->find($actorUserId);

        if ($workspace !== null && $tournament->team_id !== null && $tournament->team_id !== $workspace->id) {
            throw new AuthorizationException('You are not authorized to manage games for this tournament in the active workspace.');
        }

        $authorized = $tournament->team !== null
            ? ($actor !== null && $actor->belongsToTeam($tournament->team))
            : $tournament->created_by === $actorUserId;

        if (! $authorized) {
            throw new AuthorizationException('You are not authorized to manage games for this tournament.');
        }

        return $tournament;
    }

    /**
     * Validate and normalize both teams (Side A and Side B) and their rosters.
     *
     * @param  array<int|string, array<string, mixed>>  $rawTeams
     * @return array{A: array<string, mixed>, B: array<string, mixed>}
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    protected function validateAndNormalizeTeams(
        array $rawTeams,
        GameMode $mode,
        ?Tournament $tournament,
        int $actorUserId,
        ?Team $workspace = null,
    ): array {
        $teamsBySide = $this->indexTeamsBySide($rawTeams);
        $normalized = [];
        $usedMasterTeamIds = [];
        $actor = User::query()->find($actorUserId);

        foreach (['A', 'B'] as $side) {
            $sidePayload = $teamsBySide[$side];
            $basketballTeamId = isset($sidePayload['basketball_team_id'])
                ? (int) $sidePayload['basketball_team_id']
                : null;

            $masterTeam = null;

            if ($mode === GameMode::Tournament && $basketballTeamId === null) {
                throw ValidationException::withMessages([
                    "teams.{$side}.basketball_team_id" => 'Tournament games require registered basketball teams for both sides.',
                ]);
            }

            if ($basketballTeamId !== null) {
                $masterTeam = BasketballTeam::query()->with('team')->find($basketballTeamId);

                if ($masterTeam === null) {
                    throw ValidationException::withMessages([
                        "teams.{$side}.basketball_team_id" => 'The selected basketball team does not exist.',
                    ]);
                }

                if ($workspace !== null && $masterTeam->team_id !== $workspace->id) {
                    throw new AuthorizationException('You are not authorized to use this basketball team.');
                }

                $authorized = $masterTeam->team !== null
                    ? ($actor !== null && $actor->belongsToTeam($masterTeam->team))
                    : $masterTeam->user_id === $actorUserId;

                if (! $authorized) {
                    throw new AuthorizationException('You are not authorized to use this basketball team.');
                }

                if (in_array($masterTeam->id, $usedMasterTeamIds, true)) {
                    throw ValidationException::withMessages([
                        "teams.{$side}.basketball_team_id" => 'Both sides cannot use the same basketball team.',
                    ]);
                }

                if ($mode === GameMode::Regular && ! $masterTeam->is_regular_team) {
                    throw ValidationException::withMessages([
                        "teams.{$side}.basketball_team_id" => 'This team is only registered for tournaments and is not saved for regular games.',
                    ]);
                }

                if ($mode === GameMode::Tournament && $tournament !== null) {
                    $isParticipant = TournamentBasketballTeam::query()
                        ->where('tournament_id', $tournament->id)
                        ->where('basketball_team_id', $masterTeam->id)
                        ->where('status', 'ACTIVE')
                        ->exists();

                    if (! $isParticipant) {
                        throw ValidationException::withMessages([
                            "teams.{$side}.basketball_team_id" => 'The selected basketball team is not an active participant in this tournament.',
                        ]);
                    }
                }

                $usedMasterTeamIds[] = $masterTeam->id;
            }

            $teamName = trim((string) ($sidePayload['team_name_snapshot'] ?? $sidePayload['team_name'] ?? $masterTeam?->name ?? ''));

            if ($teamName === '') {
                throw ValidationException::withMessages([
                    "teams.{$side}.team_name_snapshot" => 'Team name is required.',
                ]);
            }

            $shortName = $sidePayload['short_name_snapshot']
                ?? $sidePayload['short_name']
                ?? $masterTeam?->short_name;

            if ($shortName !== null) {
                $shortName = trim((string) $shortName);
                $shortName = $shortName === '' ? null : $shortName;

                if ($shortName !== null && mb_strlen($shortName) > 5) {
                    throw ValidationException::withMessages([
                        "teams.{$side}.short_name_snapshot" => 'Short name cannot exceed 5 characters.',
                    ]);
                }
            }

            $primaryColor = (string) ($sidePayload['team_color_snapshot'] ?? $sidePayload['primary_color'] ?? $masterTeam?->primary_color ?? '#1E40AF');
            $this->validateHexColor($primaryColor, "teams.{$side}.team_color_snapshot");

            $secondaryColor = $sidePayload['secondary_color_snapshot']
                ?? $sidePayload['secondary_color']
                ?? $masterTeam?->secondary_color;

            if ($secondaryColor !== null) {
                $secondaryColor = trim((string) $secondaryColor);
                $secondaryColor = $secondaryColor === '' ? null : $secondaryColor;

                if ($secondaryColor !== null) {
                    $this->validateHexColor($secondaryColor, "teams.{$side}.secondary_color_snapshot");
                }
            }

            $rawPlayers = $sidePayload['players'] ?? [];

            if (! is_array($rawPlayers)) {
                throw ValidationException::withMessages([
                    "teams.{$side}.players" => 'Players must be an array.',
                ]);
            }

            $normalizedPlayers = $this->validateAndNormalizePlayers(
                rawPlayers: $rawPlayers,
                side: $side,
                mode: $mode,
                masterTeam: $masterTeam,
            );

            $normalized[$side] = [
                'basketball_team_id' => $masterTeam?->id,
                'side' => $side,
                'team_name_snapshot' => $teamName,
                'short_name_snapshot' => $shortName,
                'team_color_snapshot' => $primaryColor,
                'secondary_color_snapshot' => $secondaryColor,
                'logo_snapshot' => $sidePayload['logo_snapshot'] ?? $sidePayload['logo'] ?? $masterTeam?->logo,
                'coach_name_snapshot' => $sidePayload['coach_name_snapshot'] ?? $sidePayload['coach_name'] ?? null,
                'players' => $normalizedPlayers,
            ];
        }

        return $normalized;
    }

    /**
     * Validate and normalize players for a single game team side.
     *
     * @param  array<int, array<string, mixed>>  $rawPlayers
     * @return list<array<string, mixed>>
     *
     * @throws ValidationException
     */
    protected function validateAndNormalizePlayers(
        array $rawPlayers,
        string $side,
        GameMode $mode,
        ?BasketballTeam $masterTeam,
    ): array {
        $normalized = [];
        $seenPlayerIds = [];
        $seenJerseys = [];

        foreach ($rawPlayers as $index => $playerPayload) {
            $playerId = isset($playerPayload['player_id']) ? (int) $playerPayload['player_id'] : null;
            $masterPlayer = null;

            if ($mode === GameMode::Tournament && $playerId === null) {
                throw ValidationException::withMessages([
                    "teams.{$side}.players.{$index}.player_id" => 'Tournament games require players from the registered team roster.',
                ]);
            }

            if ($playerId !== null) {
                if ($masterTeam === null) {
                    throw ValidationException::withMessages([
                        "teams.{$side}.players.{$index}.player_id" => 'Temporary teams cannot reference master player records.',
                    ]);
                }

                $masterPlayer = Player::query()->find($playerId);

                if ($masterPlayer === null) {
                    throw ValidationException::withMessages([
                        "teams.{$side}.players.{$index}.player_id" => 'The selected player does not exist.',
                    ]);
                }

                if ($masterPlayer->basketball_team_id !== $masterTeam->id) {
                    throw ValidationException::withMessages([
                        "teams.{$side}.players.{$index}.player_id" => 'The selected player does not belong to this team roster.',
                    ]);
                }

                if (in_array($masterPlayer->id, $seenPlayerIds, true)) {
                    throw ValidationException::withMessages([
                        "teams.{$side}.players.{$index}.player_id" => 'Duplicate player in the same team roster.',
                    ]);
                }

                $seenPlayerIds[] = $masterPlayer->id;
            }

            $playerName = trim((string) ($playerPayload['player_name_snapshot'] ?? $playerPayload['name'] ?? $masterPlayer?->name ?? ''));

            if ($playerName === '') {
                throw ValidationException::withMessages([
                    "teams.{$side}.players.{$index}.player_name_snapshot" => 'Player name is required.',
                ]);
            }

            $jerseyNumber = trim((string) ($playerPayload['jersey_number_snapshot'] ?? $playerPayload['jersey_number'] ?? $masterPlayer?->jersey_number ?? ''));

            if ($jerseyNumber === '' || mb_strlen($jerseyNumber) > 4) {
                throw ValidationException::withMessages([
                    "teams.{$side}.players.{$index}.jersey_number_snapshot" => 'Jersey number is required and cannot exceed 4 characters.',
                ]);
            }

            if (in_array($jerseyNumber, $seenJerseys, true)) {
                throw ValidationException::withMessages([
                    "teams.{$side}.players.{$index}.jersey_number_snapshot" => 'Duplicate jersey number in the same team roster.',
                ]);
            }

            $seenJerseys[] = $jerseyNumber;

            $normalized[] = [
                'player_id' => $masterPlayer?->id,
                'player_name_snapshot' => $playerName,
                'jersey_number_snapshot' => $jerseyNumber,
                'photo_snapshot' => $playerPayload['photo_snapshot'] ?? $playerPayload['photo'] ?? $masterPlayer?->photo,
                'position_snapshot' => $playerPayload['position_snapshot'] ?? $playerPayload['position'] ?? $masterPlayer?->position,
                'is_captain' => (bool) ($playerPayload['is_captain'] ?? $masterPlayer?->is_captain ?? false),
                'is_starter' => (bool) ($playerPayload['is_starter'] ?? false),
                'is_active' => (bool) ($playerPayload['is_active'] ?? true),
            ];
        }

        return $normalized;
    }

    /**
     * Validate and normalize game officials payload.
     *
     * @param  array<int, array<string, mixed>>  $rawOfficials
     * @return list<array<string, mixed>>
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    protected function validateAndNormalizeOfficials(array $rawOfficials, int $actorUserId, ?Team $workspace = null): array
    {
        $normalized = [];
        $seenOfficialIds = [];
        $seenRoleNames = [];
        $actor = User::query()->find($actorUserId);

        foreach ($rawOfficials as $index => $officialPayload) {
            $officialId = isset($officialPayload['official_id']) ? (int) $officialPayload['official_id'] : null;
            $masterOfficial = null;

            if ($officialId !== null) {
                $masterOfficial = Official::query()->with('team')->find($officialId);

                if ($masterOfficial === null) {
                    throw ValidationException::withMessages([
                        "officials.{$index}.official_id" => 'The selected official does not exist.',
                    ]);
                }

                if ($workspace !== null && $masterOfficial->team_id !== null && $masterOfficial->team_id !== $workspace->id) {
                    throw new AuthorizationException('You are not authorized to assign this official.');
                }

                $authorized = $masterOfficial->team !== null
                    ? ($actor !== null && $actor->belongsToTeam($masterOfficial->team))
                    : $masterOfficial->user_id === $actorUserId;

                if (! $authorized) {
                    throw new AuthorizationException('You are not authorized to assign this official.');
                }

                if (in_array($masterOfficial->id, $seenOfficialIds, true)) {
                    throw ValidationException::withMessages([
                        "officials.{$index}.official_id" => 'Duplicate official assigned to this game.',
                    ]);
                }

                $seenOfficialIds[] = $masterOfficial->id;
            }

            $role = $this->parseOfficialRole($officialPayload['role'] ?? null, $index);
            $nameSnapshot = trim((string) ($officialPayload['name_snapshot'] ?? $officialPayload['name'] ?? $masterOfficial?->name ?? ''));

            if ($nameSnapshot === '') {
                throw ValidationException::withMessages([
                    "officials.{$index}.name_snapshot" => 'Official name is required.',
                ]);
            }

            $roleNameKey = $role.'|'.mb_strtolower($nameSnapshot);

            if (in_array($roleNameKey, $seenRoleNames, true)) {
                throw ValidationException::withMessages([
                    "officials.{$index}" => 'Duplicate official role and name in this game.',
                ]);
            }

            $seenRoleNames[] = $roleNameKey;

            $shirtNumber = $officialPayload['shirt_number'] ?? null;

            if ($shirtNumber !== null) {
                $shirtNumber = trim((string) $shirtNumber);
                $shirtNumber = $shirtNumber === '' ? null : $shirtNumber;

                if ($shirtNumber !== null && mb_strlen($shirtNumber) > 10) {
                    throw ValidationException::withMessages([
                        "officials.{$index}.shirt_number" => 'Official shirt number cannot exceed 10 characters.',
                    ]);
                }
            }

            $normalized[] = [
                'official_id' => $masterOfficial?->id,
                'name_snapshot' => $nameSnapshot,
                'country_snapshot' => $officialPayload['country_snapshot'] ?? $officialPayload['country'] ?? $masterOfficial?->country,
                'role' => $role,
                'shirt_number' => $shirtNumber,
            ];
        }

        return $normalized;
    }

    /**
     * Persist regulation GamePeriods for the game without duplicating existing periods.
     */
    protected function syncRegulationPeriods(Game $game): void
    {
        $periodsCount = max(1, (int) $game->periods_count);
        $durationSeconds = max(1, (int) $game->period_duration_seconds);

        // Remove surplus pending regulation periods if periods_count decreased before start
        GamePeriod::query()
            ->where('game_id', $game->id)
            ->where('period_type', PeriodType::Regulation->value)
            ->where('status', PeriodStatus::Pending->value)
            ->where('period_number', '>', $periodsCount)
            ->delete();

        for ($number = 1; $number <= $periodsCount; $number++) {
            $period = GamePeriod::query()
                ->where('game_id', $game->id)
                ->where('period_number', $number)
                ->first();

            if ($period === null) {
                GamePeriod::create([
                    'game_id' => $game->id,
                    'period_number' => $number,
                    'period_type' => PeriodType::Regulation,
                    'duration_seconds' => $durationSeconds,
                    'status' => PeriodStatus::Pending,
                ]);
            } elseif ($period->status === PeriodStatus::Pending) {
                $period->period_type = PeriodType::Regulation;
                $period->duration_seconds = $durationSeconds;
                $period->save();
            }
        }
    }

    /**
     * Replace officials on the given game with normalized official records.
     *
     * @param  list<array<string, mixed>>  $normalizedOfficials
     * @return Collection<int, GameOfficial>
     */
    protected function replaceGameOfficials(Game $game, array $normalizedOfficials): Collection
    {
        GameOfficial::query()->where('game_id', $game->id)->delete();

        $created = collect();

        foreach ($normalizedOfficials as $officialData) {
            $created->push(GameOfficial::create([
                'game_id' => $game->id,
                ...$officialData,
            ]));
        }

        return $created;
    }

    /**
     * Persist a GameTeam and its GamePlayers.
     *
     * @param  array<string, mixed>  $teamData
     */
    protected function createGameTeamWithPlayers(Game $game, array $teamData): GameTeam
    {
        $players = $teamData['players'];
        unset($teamData['players']);

        $gameTeam = GameTeam::create([
            'game_id' => $game->id,
            ...$teamData,
            'final_score' => 0,
        ]);

        foreach ($players as $playerData) {
            GamePlayer::create([
                'game_team_id' => $gameTeam->id,
                ...$playerData,
            ]);
        }

        return $gameTeam;
    }

    /**
     * Validate scalar game configuration numbers.
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws ValidationException
     */
    protected function validateGameConfigurationValues(array $payload): void
    {
        if (array_key_exists('periods_count', $payload) && (int) $payload['periods_count'] < 1) {
            throw ValidationException::withMessages([
                'periods_count' => 'Periods count must be at least 1.',
            ]);
        }

        if (array_key_exists('period_duration_seconds', $payload) && (int) $payload['period_duration_seconds'] < 1) {
            throw ValidationException::withMessages([
                'period_duration_seconds' => 'Period duration must be at least 1 second.',
            ]);
        }

        if (array_key_exists('target_score', $payload) && (int) $payload['target_score'] < 1) {
            throw ValidationException::withMessages([
                'target_score' => 'Target score must be at least 1.',
            ]);
        }

        if (array_key_exists('overtime_target_points', $payload) && (int) $payload['overtime_target_points'] < 1) {
            throw ValidationException::withMessages([
                'overtime_target_points' => 'Overtime target points must be at least 1.',
            ]);
        }

        if (array_key_exists('timeout_limit', $payload) && (int) $payload['timeout_limit'] < 0) {
            throw ValidationException::withMessages([
                'timeout_limit' => 'Timeout limit cannot be negative.',
            ]);
        }
    }

    /**
     * Index raw teams payload by side ('A' and 'B').
     *
     * @param  array<int|string, array<string, mixed>>  $rawTeams
     * @return array{A: array<string, mixed>, B: array<string, mixed>}
     */
    private function indexTeamsBySide(array $rawTeams): array
    {
        if (isset($rawTeams['A']) && isset($rawTeams['B']) && count($rawTeams) === 2) {
            return [
                'A' => $rawTeams['A'],
                'B' => $rawTeams['B'],
            ];
        }

        $indexed = [];

        foreach ($rawTeams as $key => $teamPayload) {
            if (! is_array($teamPayload)) {
                continue;
            }

            $side = strtoupper(trim((string) ($teamPayload['side'] ?? (is_string($key) ? $key : ''))));

            if (! in_array($side, ['A', 'B'], true)) {
                throw ValidationException::withMessages([
                    'teams' => 'Each team must specify side A or B.',
                ]);
            }

            if (isset($indexed[$side])) {
                throw ValidationException::withMessages([
                    'teams' => "Duplicate team entry for side {$side}.",
                ]);
            }

            $indexed[$side] = $teamPayload;
        }

        if (! isset($indexed['A']) || ! isset($indexed['B'])) {
            throw ValidationException::withMessages([
                'teams' => 'Both Side A and Side B teams are required.',
            ]);
        }

        return [
            'A' => $indexed['A'],
            'B' => $indexed['B'],
        ];
    }

    /**
     * Parse and normalize an official role.
     */
    private function parseOfficialRole(mixed $value, int $index): string
    {
        $normalized = is_string($value) ? strtolower(trim($value)) : '';

        if (! isset(self::OFFICIAL_ROLE_MAP[$normalized])) {
            throw ValidationException::withMessages([
                "officials.{$index}.role" => 'Invalid official role. Allowed: Crew Chief, Umpire, Referee, Game Commissioner, Chair.',
            ]);
        }

        return self::OFFICIAL_ROLE_MAP[$normalized];
    }

    /**
     * Validate #RRGGBB hex color format.
     */
    private function validateHexColor(string $color, string $field): void
    {
        if (! preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
            throw ValidationException::withMessages([
                $field => 'Color must be a valid 6-digit hex code (e.g. #1E40AF).',
            ]);
        }
    }
}
