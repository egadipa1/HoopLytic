import type {
    LiveGameEventPayload,
    LiveGamePlay,
    LiveGamePlayer,
    LiveGameTeam,
    PrimaryActionType,
} from '@/types';

export type OverlayStage = 'action' | 'subtype' | 'details' | 'confirm';

export const ACTION_SUBTYPES: Record<PrimaryActionType, string[]> = {
    MADE: [
        'Jump Shot',
        'Layup',
        'Dunk',
        'Hook Shot',
        'Other Shot',
        'Free Throw Made',
    ],
    MISSED: [
        'Jump Shot',
        'Layup',
        'Dunk',
        'Hook Shot',
        'Other Shot',
        'Free Throw Missed',
    ],
    FOUL: [
        'Personal Foul',
        'Offensive Foul',
        'Technical Foul',
        'Unsportsmanlike Foul',
        'Other Foul',
    ],
    TURNOVER: [
        'Bad Pass',
        'Traveling',
        'Double Dribble',
        'Out of Bounds',
        'Offensive Foul',
        'Shot Clock Violation',
        'Other Turnover',
    ],
};

export interface PendingPlayState {
    primaryAction: PrimaryActionType | null;
    subtype: string;
    actorTeamId: number | null;
    actorPlayerId: number | null;
    shotValue: 1 | 2;
    courtX: number | null;
    courtY: number | null;
    assistPlayerId: number | null;
    reboundType: 'OFFENSIVE' | 'DEFENSIVE' | null;
    reboundPlayerId: number | null;
    stealPlayerId: number | null;
    foulDrawnPlayerId: number | null;
    freeThrowCount: 0 | 1 | 2;
    freeThrowResults: ['MADE' | 'MISSED', 'MADE' | 'MISSED'];
    correctionReason: string;
}

export function createEmptyPendingPlayState(): PendingPlayState {
    return {
        primaryAction: null,
        subtype: '',
        actorTeamId: null,
        actorPlayerId: null,
        shotValue: 1,
        courtX: null,
        courtY: null,
        assistPlayerId: null,
        reboundType: null,
        reboundPlayerId: null,
        stealPlayerId: null,
        foulDrawnPlayerId: null,
        freeThrowCount: 0,
        freeThrowResults: ['MADE', 'MADE'],
        correctionReason: '',
    };
}

export function getAttackingAndDefendingTeams(
    teamA: LiveGameTeam | null,
    teamB: LiveGameTeam | null,
    possessionGameTeamId: number | null,
): {
    offenseTeam: LiveGameTeam | null;
    defenseTeam: LiveGameTeam | null;
} {
    const teams = [teamA, teamB].filter(
        (t): t is LiveGameTeam => t !== null,
    );

    if (possessionGameTeamId === null) {
        return { offenseTeam: null, defenseTeam: null };
    }

    const offenseTeam =
        teams.find((t) => t.id === possessionGameTeamId) ?? null;
    const defenseTeam =
        offenseTeam !== null
            ? (teams.find((t) => t.id !== offenseTeam.id) ?? null)
            : null;

    return { offenseTeam, defenseTeam };
}

export interface ActionEligibility {
    enabled: boolean;
    reason: string | null;
}

export function getPrimaryActionEligibility(
    action: PrimaryActionType,
    canRecord: boolean,
    possessionGameTeamId: number | null,
): ActionEligibility {
    if (!canRecord) {
        return {
            enabled: false,
            reason: 'Pertandingan harus berstatus LIVE atau PAUSED untuk mencatat aksi.',
        };
    }

    if (
        (action === 'MADE' || action === 'MISSED' || action === 'TURNOVER') &&
        possessionGameTeamId === null
    ) {
        return {
            enabled: false,
            reason: 'Tetapkan tim yang menguasai bola (possession) terlebih dahulu.',
        };
    }

    return { enabled: true, reason: null };
}

export function getFoulActorRule(
    subtype: string,
): 'DEFENSE' | 'OFFENSE' | 'ANY' {
    if (subtype === 'Personal Foul') {
        return 'DEFENSE';
    }

    if (subtype === 'Offensive Foul') {
        return 'OFFENSE';
    }

    return 'ANY';
}

export function getEligibleActorTeamId(
    action: PrimaryActionType | null,
    subtype: string,
    possessionGameTeamId: number | null,
    teamA: LiveGameTeam | null,
    teamB: LiveGameTeam | null,
    explicitTeamId: number | null,
): number | null {
    const { offenseTeam, defenseTeam } = getAttackingAndDefendingTeams(
        teamA,
        teamB,
        possessionGameTeamId,
    );

    if (action === 'MADE' || action === 'MISSED' || action === 'TURNOVER') {
        return offenseTeam?.id ?? null;
    }

    if (action === 'FOUL') {
        const rule = getFoulActorRule(subtype);
        if (rule === 'DEFENSE') {
            return defenseTeam?.id ?? null;
        }
        if (rule === 'OFFENSE') {
            return offenseTeam?.id ?? null;
        }
        return explicitTeamId ?? offenseTeam?.id ?? teamA?.id ?? null;
    }

    return explicitTeamId;
}

export function getPlayerPanelEligibility(
    player: LiveGamePlayer,
    action: PrimaryActionType | null,
    subtype: string,
    possessionGameTeamId: number | null,
    teamA: LiveGameTeam | null,
    teamB: LiveGameTeam | null,
): ActionEligibility {
    const { offenseTeam, defenseTeam } = getAttackingAndDefendingTeams(
        teamA,
        teamB,
        possessionGameTeamId,
    );

    if (action === null) {
        if (
            possessionGameTeamId !== null &&
            player.gameTeamId !== possessionGameTeamId
        ) {
            return {
                enabled: true,
                reason: null,
            };
        }

        return { enabled: true, reason: null };
    }

    if (action === 'MADE' || action === 'MISSED' || action === 'TURNOVER') {
        if (offenseTeam === null) {
            return {
                enabled: false,
                reason: 'Tetapkan possession tim terlebih dahulu.',
            };
        }

        if (player.gameTeamId !== offenseTeam.id) {
            return {
                enabled: false,
                reason: 'Tim ini sedang tidak menguasai bola.',
            };
        }

        return { enabled: true, reason: null };
    }

    if (action === 'FOUL') {
        const rule = getFoulActorRule(subtype);
        if (rule === 'DEFENSE') {
            if (defenseTeam === null) {
                return {
                    enabled: false,
                    reason: 'Tetapkan possession tim terlebih dahulu.',
                };
            }
            if (player.gameTeamId !== defenseTeam.id) {
                return {
                    enabled: false,
                    reason: 'Personal Foul dilakukan oleh pemain tim bertahan.',
                };
            }
        } else if (rule === 'OFFENSE') {
            if (offenseTeam === null) {
                return {
                    enabled: false,
                    reason: 'Tetapkan possession tim terlebih dahulu.',
                };
            }
            if (player.gameTeamId !== offenseTeam.id) {
                return {
                    enabled: false,
                    reason: 'Offensive Foul dilakukan oleh pemain tim penyerang.',
                };
            }
        }
    }

    return { enabled: true, reason: null };
}

export function buildPlayEventPayloads(
    state: PendingPlayState,
    teamA: LiveGameTeam | null,
    teamB: LiveGameTeam | null,
): LiveGameEventPayload[] {
    if (state.primaryAction === null || state.subtype === '') {
        return [];
    }

    const teams = [teamA, teamB].filter(
        (t): t is LiveGameTeam => t !== null,
    );
    const allPlayers = teams.flatMap((t) => t.players);
    const actorPlayer =
        allPlayers.find((p) => p.id === state.actorPlayerId) ?? null;
    const teamId = actorPlayer?.gameTeamId ?? state.actorTeamId;
    const opponentTeam =
        teamId !== null
            ? (teams.find((t) => t.id !== teamId) ?? null)
            : null;
    const playerId = actorPlayer?.id ?? null;

    const events: LiveGameEventPayload[] = [];

    if (state.primaryAction === 'MADE') {
        const isFt = state.subtype === 'Free Throw Made';
        const points = isFt ? 1 : state.shotValue;

        events.push({
            event_role: 'PRIMARY',
            event_type: 'MADE',
            event_subtype: state.subtype,
            game_team_id: teamId,
            game_player_id: playerId,
            shot_value: isFt ? 1 : state.shotValue,
            points_awarded: points,
            result: 'MADE',
            court_x: isFt ? null : state.courtX,
            court_y: isFt ? null : state.courtY,
        });

        if (
            !isFt &&
            state.assistPlayerId !== null &&
            state.assistPlayerId !== playerId &&
            teamId !== null
        ) {
            events.push({
                event_role: 'ASSIST',
                event_type: null,
                event_subtype: 'Assist',
                game_team_id: teamId,
                game_player_id: state.assistPlayerId,
                related_game_player_id: playerId,
            });
        }
    } else if (state.primaryAction === 'MISSED') {
        const isFt = state.subtype === 'Free Throw Missed';

        events.push({
            event_role: 'PRIMARY',
            event_type: 'MISSED',
            event_subtype: state.subtype,
            game_team_id: teamId,
            game_player_id: playerId,
            shot_value: isFt ? 1 : state.shotValue,
            points_awarded: 0,
            result: 'MISSED',
            court_x: isFt ? null : state.courtX,
            court_y: isFt ? null : state.courtY,
        });

        if (state.reboundPlayerId !== null) {
            const rebounder = allPlayers.find(
                (p) => p.id === state.reboundPlayerId,
            );
            if (rebounder) {
                const isOffensive = rebounder.gameTeamId === teamId;
                events.push({
                    event_role: 'REBOUND',
                    event_type: null,
                    event_subtype: isOffensive
                        ? 'Offensive Rebound'
                        : 'Defensive Rebound',
                    game_team_id: rebounder.gameTeamId,
                    game_player_id: rebounder.id,
                    related_game_player_id: playerId,
                });
            }
        }
    } else if (state.primaryAction === 'FOUL') {
        const foulDrawnPlayer =
            allPlayers.find((p) => p.id === state.foulDrawnPlayerId) ?? null;
        const foulDrawnTeamId =
            foulDrawnPlayer?.gameTeamId ?? opponentTeam?.id ?? null;

        events.push({
            event_role: 'PRIMARY',
            event_type: 'FOUL',
            event_subtype: state.subtype,
            game_team_id: teamId,
            game_player_id: playerId,
            related_game_player_id: state.foulDrawnPlayerId,
        });

        if (foulDrawnPlayer !== null && foulDrawnTeamId !== null) {
            events.push({
                event_role: 'FOUL_DRAWN',
                event_type: null,
                event_subtype: 'Foul Drawn',
                game_team_id: foulDrawnTeamId,
                game_player_id: foulDrawnPlayer.id,
                related_game_player_id: playerId,
            });

            for (let i = 0; i < state.freeThrowCount; i++) {
                const ftResult = state.freeThrowResults[i];
                events.push({
                    event_role: 'FREE_THROW',
                    event_type: null,
                    event_subtype:
                        ftResult === 'MADE'
                            ? 'Free Throw Made'
                            : 'Free Throw Missed',
                    game_team_id: foulDrawnTeamId,
                    game_player_id: foulDrawnPlayer.id,
                    shot_value: 1,
                    points_awarded: ftResult === 'MADE' ? 1 : 0,
                    result: ftResult,
                });
            }
        }
    } else if (state.primaryAction === 'TURNOVER') {
        events.push({
            event_role: 'PRIMARY',
            event_type: 'TURNOVER',
            event_subtype: state.subtype,
            game_team_id: teamId,
            game_player_id: playerId,
            related_game_player_id: state.stealPlayerId,
        });

        if (state.stealPlayerId !== null && opponentTeam !== null) {
            events.push({
                event_role: 'STEAL',
                event_type: null,
                event_subtype: 'Steal',
                game_team_id: opponentTeam.id,
                game_player_id: state.stealPlayerId,
                related_game_player_id: playerId,
            });
        }
    }

    return events;
}

export function hydratePendingStateFromPlay(
    play: LiveGamePlay,
): PendingPlayState {
    const base = createEmptyPendingPlayState();
    const activeEvents = play.events.filter((e) => e.voidedAt === null);
    const primary = activeEvents.find((e) => e.eventRole === 'PRIMARY');

    if (!primary || !primary.eventType) {
        return base;
    }

    const assist = activeEvents.find((e) => e.eventRole === 'ASSIST');
    const rebound = activeEvents.find((e) => e.eventRole === 'REBOUND');
    const steal = activeEvents.find((e) => e.eventRole === 'STEAL');
    const foulDrawn = activeEvents.find((e) => e.eventRole === 'FOUL_DRAWN');
    const fts = activeEvents.filter((e) => e.eventRole === 'FREE_THROW');

    return {
        primaryAction: primary.eventType,
        subtype: primary.eventSubtype ?? ACTION_SUBTYPES[primary.eventType][0],
        actorTeamId: primary.gameTeamId,
        actorPlayerId: primary.gamePlayerId,
        shotValue: primary.shotValue === 2 ? 2 : 1,
        courtX: primary.courtX,
        courtY: primary.courtY,
        assistPlayerId: assist?.gamePlayerId ?? null,
        reboundType: rebound
            ? rebound.eventSubtype === 'Offensive Rebound'
                ? 'OFFENSIVE'
                : 'DEFENSIVE'
            : null,
        reboundPlayerId: rebound?.gamePlayerId ?? null,
        stealPlayerId: steal?.gamePlayerId ?? null,
        foulDrawnPlayerId: foulDrawn?.gamePlayerId ?? null,
        freeThrowCount: Math.min(2, fts.length) as 0 | 1 | 2,
        freeThrowResults: [
            fts[0]?.result === 'MISSED' ? 'MISSED' : 'MADE',
            fts[1]?.result === 'MISSED' ? 'MISSED' : 'MADE',
        ],
        correctionReason: play.correctionReason ?? '',
    };
}
