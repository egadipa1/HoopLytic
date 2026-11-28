<?php

namespace App\Actions\Concerns;

use App\Enums\EventRole;
use App\Enums\EventType;
use App\Enums\GameStatus;
use App\Models\Game;
use App\Models\GameEvent;
use App\Models\GamePeriod;
use App\Models\GamePlayer;
use App\Models\GameTeam;
use Illuminate\Validation\ValidationException;

trait HandlesGamePlayPayload
{
    /**
     * Ensure the game status allows recording or modifying plays.
     */
    protected function ensureGameIsRecordable(Game $game): void
    {
        if (! in_array($game->status, [GameStatus::Live, GameStatus::Paused], true)) {
            throw ValidationException::withMessages([
                'game' => 'Plays can only be recorded or modified when the game is LIVE or PAUSED.',
            ]);
        }
    }

    /**
     * Validate and resolve the period belonging to the given game.
     */
    protected function resolveValidPeriod(Game $game, int $periodId): GamePeriod
    {
        $period = GamePeriod::query()->find($periodId);

        if ($period === null || $period->game_id !== $game->id) {
            throw ValidationException::withMessages([
                'game_period_id' => 'The selected period does not belong to this game.',
            ]);
        }

        return $period;
    }

    /**
     * Validate and normalize an array of play event payloads.
     *
     * @param  array<int, array<string, mixed>>  $rawEvents
     * @return list<array<string, mixed>>
     */
    protected function validateAndNormalizeEvents(Game $game, array $rawEvents): array
    {
        if ($rawEvents === []) {
            throw ValidationException::withMessages([
                'events' => 'A play must contain at least one event.',
            ]);
        }

        $teamIds = GameTeam::query()
            ->where('game_id', $game->id)
            ->pluck('id')
            ->all();

        $playersById = GamePlayer::query()
            ->whereIn('game_team_id', $teamIds)
            ->get()
            ->keyBy('id');

        $normalized = [];
        $hasPrimaryOrTimeout = false;
        $seenSignatures = [];

        foreach ($rawEvents as $index => $rawEvent) {
            $role = $this->parseEventRole($rawEvent['event_role'] ?? null, $index);
            $type = $this->parseEventType($rawEvent['event_type'] ?? null, $role, $index);
            $subtype = isset($rawEvent['event_subtype']) ? (string) $rawEvent['event_subtype'] : null;

            if ($role === EventRole::Primary) {
                $hasPrimaryOrTimeout = true;
            } elseif ($role === EventRole::OtherDetail && strtoupper((string) $subtype) === 'TIMEOUT') {
                $hasPrimaryOrTimeout = true;
            }

            $gameTeamId = isset($rawEvent['game_team_id']) ? (int) $rawEvent['game_team_id'] : null;
            $gamePlayerId = isset($rawEvent['game_player_id']) ? (int) $rawEvent['game_player_id'] : null;
            $relatedPlayerId = isset($rawEvent['related_game_player_id']) ? (int) $rawEvent['related_game_player_id'] : null;

            if ($gameTeamId !== null && ! in_array($gameTeamId, $teamIds, true)) {
                throw ValidationException::withMessages([
                    "events.{$index}.game_team_id" => 'The selected team does not belong to this game.',
                ]);
            }

            if ($gamePlayerId !== null) {
                $player = $playersById->get($gamePlayerId);

                if ($player === null) {
                    throw ValidationException::withMessages([
                        "events.{$index}.game_player_id" => 'The selected player does not belong to this game.',
                    ]);
                }

                if ($gameTeamId !== null && $player->game_team_id !== $gameTeamId) {
                    throw ValidationException::withMessages([
                        "events.{$index}.game_player_id" => 'The selected player does not belong to the selected team.',
                    ]);
                }

                $gameTeamId ??= $player->game_team_id;
            }

            if ($relatedPlayerId !== null && ! $playersById->has($relatedPlayerId)) {
                throw ValidationException::withMessages([
                    "events.{$index}.related_game_player_id" => 'The related player does not belong to this game.',
                ]);
            }

            $courtX = isset($rawEvent['court_x']) ? (float) $rawEvent['court_x'] : null;
            $courtY = isset($rawEvent['court_y']) ? (float) $rawEvent['court_y'] : null;

            if ($courtX !== null && ($courtX < 0 || $courtX > 100)) {
                throw ValidationException::withMessages([
                    "events.{$index}.court_x" => 'Court X coordinate must be between 0 and 100.',
                ]);
            }

            if ($courtY !== null && ($courtY < 0 || $courtY > 100)) {
                throw ValidationException::withMessages([
                    "events.{$index}.court_y" => 'Court Y coordinate must be between 0 and 100.',
                ]);
            }

            $shotValue = isset($rawEvent['shot_value']) ? (int) $rawEvent['shot_value'] : null;
            $pointsAwarded = $this->resolvePointsAwarded($rawEvent, $role, $type, $shotValue);
            $result = $this->resolveResult($rawEvent, $role, $type, $pointsAwarded);

            if ($role !== EventRole::FreeThrow) {
                $signature = implode('|', [
                    $role->value,
                    $type?->value ?? '',
                    $subtype ?? '',
                    (string) ($gameTeamId ?? ''),
                    (string) ($gamePlayerId ?? ''),
                    (string) ($relatedPlayerId ?? ''),
                ]);

                if (in_array($signature, $seenSignatures, true)) {
                    throw ValidationException::withMessages([
                        "events.{$index}" => 'Duplicate event detected in play payload.',
                    ]);
                }

                $seenSignatures[] = $signature;
            }

            $normalized[] = [
                'game_team_id' => $gameTeamId,
                'game_player_id' => $gamePlayerId,
                'event_role' => $role,
                'event_type' => $type,
                'event_subtype' => $subtype,
                'related_game_player_id' => $relatedPlayerId,
                'shot_value' => $shotValue,
                'points_awarded' => $pointsAwarded,
                'result' => $result,
                'court_x' => $courtX,
                'court_y' => $courtY,
                'sequence_number' => isset($rawEvent['sequence_number']) ? (int) $rawEvent['sequence_number'] : ($index + 1),
                'metadata' => $rawEvent['metadata'] ?? null,
            ];
        }

        if (! $hasPrimaryOrTimeout) {
            throw ValidationException::withMessages([
                'events' => 'A play must include at least one PRIMARY event or a TIMEOUT detail event.',
            ]);
        }

        return $normalized;
    }

    /**
     * Recalculate final_score on both GameTeams of the game from active GameEvents.
     *
     * @return array{A: int, B: int}
     */
    protected function recalculateGameTeamScores(Game $game): array
    {
        $teams = GameTeam::query()
            ->where('game_id', $game->id)
            ->get()
            ->keyBy('id');

        $scoresByTeamId = GameEvent::query()
            ->active()
            ->whereHas('gamePlay', fn ($query) => $query->where('game_id', $game->id)->active())
            ->whereNotNull('game_team_id')
            ->selectRaw('game_team_id, COALESCE(SUM(points_awarded), 0) as total_points')
            ->groupBy('game_team_id')
            ->pluck('total_points', 'game_team_id');

        $result = ['A' => 0, 'B' => 0];

        foreach ($teams as $team) {
            $score = (int) ($scoresByTeamId[$team->id] ?? 0);

            if ($team->final_score !== $score) {
                $team->final_score = $score;
                $team->save();
            }

            if (isset($result[$team->side])) {
                $result[$team->side] = $score;
            }
        }

        return $result;
    }

    /**
     * Get current team scores indexed by side ('A' and 'B').
     *
     * @return array{A: int, B: int}
     */
    protected function getCurrentSideScores(Game $game): array
    {
        $teams = GameTeam::query()
            ->where('game_id', $game->id)
            ->pluck('final_score', 'side');

        return [
            'A' => (int) ($teams['A'] ?? 0),
            'B' => (int) ($teams['B'] ?? 0),
        ];
    }

    /**
     * Parse and validate EventRole.
     */
    private function parseEventRole(mixed $value, int $index): EventRole
    {
        if ($value instanceof EventRole) {
            return $value;
        }

        $role = is_string($value) ? EventRole::tryFrom($value) : null;

        if ($role === null) {
            throw ValidationException::withMessages([
                "events.{$index}.event_role" => 'Invalid event role.',
            ]);
        }

        return $role;
    }

    /**
     * Parse and validate EventType against EventRole rules.
     */
    private function parseEventType(mixed $value, EventRole $role, int $index): ?EventType
    {
        if ($role === EventRole::Primary) {
            if ($value instanceof EventType) {
                return $value;
            }

            $type = is_string($value) ? EventType::tryFrom($value) : null;

            if ($type === null) {
                throw ValidationException::withMessages([
                    "events.{$index}.event_type" => 'PRIMARY events must have a valid event_type (MADE, MISSED, FOUL, TURNOVER).',
                ]);
            }

            return $type;
        }

        if ($value !== null) {
            throw ValidationException::withMessages([
                "events.{$index}.event_type" => 'Related events must have event_type set to null.',
            ]);
        }

        return null;
    }

    /**
     * Resolve points_awarded consistently from payload, role, type, and shot_value.
     *
     * @param  array<string, mixed>  $rawEvent
     */
    private function resolvePointsAwarded(array $rawEvent, EventRole $role, ?EventType $type, ?int $shotValue): int
    {
        if (array_key_exists('points_awarded', $rawEvent) && $rawEvent['points_awarded'] !== null) {
            return (int) $rawEvent['points_awarded'];
        }

        if ($role === EventRole::Primary && $type === EventType::Made) {
            return $shotValue ?? 1;
        }

        if ($role === EventRole::FreeThrow) {
            $isMade = strtoupper((string) ($rawEvent['result'] ?? '')) === 'MADE'
                || ($rawEvent['event_subtype'] ?? null) === 'Free Throw Made';

            return $isMade ? 1 : 0;
        }

        return 0;
    }

    /**
     * Resolve result string ('MADE' / 'MISSED' / null).
     *
     * @param  array<string, mixed>  $rawEvent
     */
    private function resolveResult(array $rawEvent, EventRole $role, ?EventType $type, int $pointsAwarded): ?string
    {
        if (array_key_exists('result', $rawEvent)) {
            return $rawEvent['result'] !== null ? (string) $rawEvent['result'] : null;
        }

        if ($role === EventRole::Primary && in_array($type, [EventType::Made, EventType::Missed], true)) {
            return $type->value;
        }

        if ($role === EventRole::FreeThrow) {
            return $pointsAwarded > 0 ? 'MADE' : 'MISSED';
        }

        return null;
    }
}
