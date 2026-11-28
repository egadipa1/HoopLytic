<?php

namespace App\Services;

use App\Enums\EventRole;
use App\Enums\EventType;
use App\Enums\PossessionChangeSource;
use App\Models\Game;
use App\Models\GameEvent;
use App\Models\GamePeriod;
use App\Models\GamePlay;
use App\Models\GamePossessionChange;
use App\Models\GameTeam;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PossessionService
{
    /**
     * Evaluate a play's events and apply any deterministic automatic possession change.
     *
     * @param  Collection<int, GameEvent>  $events
     */
    public function applyPlayPossession(
        Game $game,
        GamePlay $play,
        Collection $events,
        ?int $actorUserId = null,
    ): ?GamePossessionChange {
        $resolution = $this->resolvePlayPossession($game, $events);

        if ($resolution === null) {
            return null;
        }

        $targetTeamId = $resolution['to_game_team_id'];

        if ($game->possession_game_team_id === $targetTeamId) {
            return null;
        }

        return $this->recordPossessionChange(
            game: $game,
            toTeamId: $targetTeamId,
            source: PossessionChangeSource::Automatic,
            reason: $resolution['reason'],
            actorUserId: $actorUserId,
            play: $play,
            periodId: $play->game_period_id,
            clockSeconds: $play->clock_seconds,
        );
    }

    /**
     * Manually set the team in possession of the ball and log the change.
     */
    public function setManualPossession(
        Game $game,
        GameTeam $toTeam,
        ?int $actorUserId = null,
        ?string $reason = null,
        ?GamePeriod $period = null,
        ?int $clockSeconds = null,
    ): ?GamePossessionChange {
        return $this->setExplicitPossession(
            game: $game,
            toTeam: $toTeam,
            source: PossessionChangeSource::Manual,
            actorUserId: $actorUserId,
            reason: $reason,
            period: $period,
            clockSeconds: $clockSeconds,
        );
    }

    /**
     * Set initial possession for a game and log it with INITIAL source.
     */
    public function setInitialPossession(
        Game $game,
        GameTeam $toTeam,
        ?int $actorUserId = null,
        ?string $reason = null,
        ?GamePeriod $period = null,
        ?int $clockSeconds = null,
    ): ?GamePossessionChange {
        return $this->setExplicitPossession(
            game: $game,
            toTeam: $toTeam,
            source: PossessionChangeSource::Initial,
            actorUserId: $actorUserId,
            reason: $reason,
            period: $period,
            clockSeconds: $clockSeconds,
        );
    }

    /**
     * Apply a period-rule possession change and log it with PERIOD_RULE source.
     */
    public function applyPeriodRulePossession(
        Game $game,
        GameTeam $toTeam,
        GamePeriod $period,
        ?int $actorUserId = null,
        ?string $reason = null,
        ?int $clockSeconds = null,
    ): ?GamePossessionChange {
        return $this->setExplicitPossession(
            game: $game,
            toTeam: $toTeam,
            source: PossessionChangeSource::PeriodRule,
            actorUserId: $actorUserId,
            reason: $reason,
            period: $period,
            clockSeconds: $clockSeconds,
        );
    }

    /**
     * Restore game possession state and timeline after a play is voided, preserving manual history.
     */
    public function syncPossessionAfterVoid(Game $game, GamePlay $voidedPlay): void
    {
        $this->recalculateTimeline($game);
    }

    /**
     * Re-evaluate possession timeline after an existing play is updated.
     *
     * @param  Collection<int, GameEvent>  $newEvents
     */
    public function syncPossessionAfterUpdate(
        Game $game,
        GamePlay $play,
        Collection $newEvents,
        ?int $actorUserId = null,
    ): ?GamePossessionChange {
        $this->recalculateTimeline($game, $actorUserId);

        return GamePossessionChange::query()
            ->where('game_id', $game->id)
            ->where('play_id', $play->id)
            ->where('change_source', PossessionChangeSource::Automatic)
            ->first();
    }

    /**
     * Rebuild automatic possession transitions across active plays in chronological order
     * while preserving all INITIAL, MANUAL, and PERIOD_RULE history records.
     */
    public function recalculateTimeline(Game $game, ?int $fallbackActorUserId = null): void
    {
        // Remove stale AUTOMATIC transitions from voided plays
        GamePossessionChange::query()
            ->where('game_id', $game->id)
            ->where('change_source', PossessionChangeSource::Automatic)
            ->whereNotNull('play_id')
            ->whereHas('gamePlay', fn ($query) => $query->whereNotNull('voided_at'))
            ->delete();

        $autoChangeIdsByPlayId = GamePossessionChange::query()
            ->where('game_id', $game->id)
            ->where('change_source', PossessionChangeSource::Automatic)
            ->whereNotNull('play_id')
            ->pluck('id', 'play_id');

        $nonAutomaticChanges = GamePossessionChange::query()
            ->where('game_id', $game->id)
            ->where('change_source', '!=', PossessionChangeSource::Automatic)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->map(fn (GamePossessionChange $change): array => [
                'kind' => 'change',
                'timestamp' => $change->change_source === PossessionChangeSource::Initial
                    ? -1
                    : ($change->created_at?->timestamp ?? 0),
                'anchor_id' => $change->id,
                'sequence' => 0,
                'model' => $change,
            ]);

        $lastAnchorId = 0;
        $activePlays = GamePlay::query()
            ->where('game_id', $game->id)
            ->active()
            ->with(['gameEvents' => fn ($query) => $query->active()->orderBy('sequence_number')])
            ->orderBy('sequence_number')
            ->get()
            ->map(function (GamePlay $play) use ($autoChangeIdsByPlayId, &$lastAnchorId): array {
                $anchorId = $autoChangeIdsByPlayId->get($play->id);

                if ($anchorId !== null) {
                    $lastAnchorId = (int) $anchorId;
                }

                return [
                    'kind' => 'play',
                    'timestamp' => $play->created_at?->timestamp ?? 0,
                    'anchor_id' => $lastAnchorId,
                    'sequence' => $play->sequence_number,
                    'model' => $play,
                ];
            });

        $timeline = $nonAutomaticChanges
            ->concat($activePlays)
            ->sort(function (array $a, array $b): int {
                $timeCmp = $a['timestamp'] <=> $b['timestamp'];

                if ($timeCmp !== 0) {
                    return $timeCmp;
                }

                $anchorCmp = $a['anchor_id'] <=> $b['anchor_id'];

                if ($anchorCmp !== 0) {
                    return $anchorCmp;
                }

                return $a['sequence'] <=> $b['sequence'];
            })
            ->values();

        $currentPossession = null;

        foreach ($timeline as $entry) {
            if ($entry['kind'] === 'change') {
                /** @var GamePossessionChange $change */
                $change = $entry['model'];
                $currentPossession = $change->to_game_team_id;

                continue;
            }

            /** @var GamePlay $play */
            $play = $entry['model'];
            $play->possession_before_game_team_id = $currentPossession;

            $resolution = $this->resolvePlayPossession($game, $play->gameEvents);
            $existingAuto = GamePossessionChange::query()
                ->where('game_id', $game->id)
                ->where('play_id', $play->id)
                ->where('change_source', PossessionChangeSource::Automatic)
                ->orderBy('id')
                ->first();

            if ($resolution !== null && $resolution['to_game_team_id'] !== $currentPossession) {
                $targetTeamId = $resolution['to_game_team_id'];

                if ($existingAuto !== null) {
                    $existingAuto->update([
                        'from_game_team_id' => $currentPossession,
                        'to_game_team_id' => $targetTeamId,
                        'reason' => $resolution['reason'],
                    ]);
                } else {
                    GamePossessionChange::create([
                        'game_id' => $game->id,
                        'play_id' => $play->id,
                        'game_period_id' => $play->game_period_id,
                        'clock_seconds' => $play->clock_seconds,
                        'from_game_team_id' => $currentPossession,
                        'to_game_team_id' => $targetTeamId,
                        'change_source' => PossessionChangeSource::Automatic,
                        'reason' => $resolution['reason'],
                        'created_by' => $play->created_by ?? $fallbackActorUserId,
                        'created_at' => $play->created_at ?? now(),
                    ]);
                }

                $currentPossession = $targetTeamId;
            } elseif ($existingAuto !== null) {
                $existingAuto->delete();
            }

            $play->possession_after_game_team_id = $currentPossession;
            $play->save();
        }

        if ($game->possession_game_team_id !== $currentPossession) {
            $game->possession_game_team_id = $currentPossession;
            $game->save();
        }
    }

    /**
     * Set possession explicitly for MANUAL, INITIAL, or PERIOD_RULE transitions.
     */
    private function setExplicitPossession(
        Game $game,
        GameTeam $toTeam,
        PossessionChangeSource $source,
        ?int $actorUserId = null,
        ?string $reason = null,
        ?GamePeriod $period = null,
        ?int $clockSeconds = null,
    ): ?GamePossessionChange {
        if ($toTeam->game_id !== $game->id) {
            throw ValidationException::withMessages([
                'to_game_team_id' => 'The selected team does not belong to this game.',
            ]);
        }

        if ($period !== null && $period->game_id !== $game->id) {
            throw ValidationException::withMessages([
                'game_period_id' => 'The selected period does not belong to this game.',
            ]);
        }

        return DB::transaction(function () use ($game, $toTeam, $source, $actorUserId, $reason, $period, $clockSeconds): ?GamePossessionChange {
            $lockedGame = Game::query()->whereKey($game->id)->lockForUpdate()->firstOrFail();

            if ($lockedGame->possession_game_team_id === $toTeam->id) {
                return null;
            }

            $change = $this->recordPossessionChange(
                game: $lockedGame,
                toTeamId: $toTeam->id,
                source: $source,
                reason: $reason,
                actorUserId: $actorUserId,
                play: null,
                periodId: $period?->id,
                clockSeconds: $clockSeconds,
            );

            $game->possession_game_team_id = $lockedGame->possession_game_team_id;

            return $change;
        });
    }

    /**
     * Persist a GamePossessionChange record and update Game (and Play if present).
     */
    private function recordPossessionChange(
        Game $game,
        int $toTeamId,
        PossessionChangeSource $source,
        ?string $reason,
        ?int $actorUserId,
        ?GamePlay $play,
        ?int $periodId,
        ?int $clockSeconds,
    ): GamePossessionChange {
        $fromTeamId = $game->possession_game_team_id;

        $game->possession_game_team_id = $toTeamId;
        $game->save();

        if ($play !== null) {
            $play->possession_after_game_team_id = $toTeamId;
            $play->save();
        }

        return GamePossessionChange::create([
            'game_id' => $game->id,
            'play_id' => $play?->id,
            'game_period_id' => $periodId,
            'clock_seconds' => $clockSeconds,
            'from_game_team_id' => $fromTeamId,
            'to_game_team_id' => $toTeamId,
            'change_source' => $source,
            'reason' => $reason,
            'created_by' => $actorUserId,
            'created_at' => now(),
        ]);
    }

    /**
     * Resolve deterministic automatic possession target from a play's ordered events.
     * Returns null for ambiguous / non-deterministic events.
     *
     * @param  Collection<int, GameEvent>  $events
     * @return array{to_game_team_id: int, reason: string}|null
     */
    private function resolvePlayPossession(Game $game, Collection $events): ?array
    {
        $teamIds = $game->gameTeams()->pluck('id')->all();

        if (count($teamIds) < 2) {
            return null;
        }

        $orderedEvents = $events->sortBy('sequence_number')->values();
        $resolved = null;

        foreach ($orderedEvents as $event) {
            if ($event->game_team_id === null) {
                continue;
            }

            if ($event->event_role === EventRole::Primary) {
                if ($event->event_type === EventType::Made && ! in_array($event->event_subtype, ['Free Throw Made', 'Free Throw Missed'], true)) {
                    $opponentId = $this->findOpponentTeamId($teamIds, $event->game_team_id);

                    if ($opponentId !== null) {
                        $resolved = [
                            'to_game_team_id' => $opponentId,
                            'reason' => 'Made field goal',
                        ];
                    }
                } elseif ($event->event_type === EventType::Turnover) {
                    $opponentId = $this->findOpponentTeamId($teamIds, $event->game_team_id);

                    if ($opponentId !== null) {
                        $resolved = [
                            'to_game_team_id' => $opponentId,
                            'reason' => 'Turnover',
                        ];
                    }
                } elseif ($event->event_type === EventType::Foul && $event->event_subtype === 'Offensive Foul') {
                    $opponentId = $this->findOpponentTeamId($teamIds, $event->game_team_id);

                    if ($opponentId !== null) {
                        $resolved = [
                            'to_game_team_id' => $opponentId,
                            'reason' => 'Offensive foul',
                        ];
                    }
                }
            } elseif ($event->event_role === EventRole::Rebound) {
                $isOffensive = strtolower(trim((string) $event->event_subtype)) === 'offensive rebound';

                $resolved = [
                    'to_game_team_id' => $event->game_team_id,
                    'reason' => $isOffensive ? 'Offensive rebound' : 'Defensive rebound',
                ];
            }
        }

        return $resolved;
    }

    /**
     * Find the opposing GameTeam ID for a two-team 3x3 game.
     *
     * @param  list<int>  $teamIds
     */
    private function findOpponentTeamId(array $teamIds, int $teamId): ?int
    {
        foreach ($teamIds as $candidateId) {
            if ($candidateId !== $teamId) {
                return $candidateId;
            }
        }

        return null;
    }
}
