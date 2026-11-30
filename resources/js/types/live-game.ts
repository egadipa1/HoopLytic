export type PrimaryActionType = 'MADE' | 'MISSED' | 'FOUL' | 'TURNOVER';

export type EventRoleType =
    | 'PRIMARY'
    | 'ASSIST'
    | 'REBOUND'
    | 'STEAL'
    | 'FOUL_DRAWN'
    | 'FREE_THROW'
    | 'OTHER_DETAIL';

export interface LiveGamePlayer {
    id: number;
    gameTeamId: number;
    name: string;
    jerseyNumber: number | null;
    position: string | null;
    isCaptain: boolean;
    isStarter: boolean;
}

export interface LiveGameTeam {
    id: number;
    side: 'A' | 'B';
    name: string;
    shortName: string | null;
    primaryColor: string;
    secondaryColor: string | null;
    coachName: string | null;
    finalScore: number;
    players: LiveGamePlayer[];
}

export interface LiveGamePeriod {
    id: number;
    periodNumber: number;
    periodType: 'REGULATION' | 'OVERTIME';
    durationSeconds: number;
    status: 'PENDING' | 'LIVE' | 'ENDED';
    startedAt: string | null;
    endedAt: string | null;
}

export interface LiveGameEvent {
    id: number;
    gameTeamId: number | null;
    gamePlayerId: number | null;
    relatedGamePlayerId: number | null;
    eventRole: EventRoleType;
    eventType: PrimaryActionType | null;
    eventSubtype: string | null;
    shotValue: number | null;
    pointsAwarded: number;
    result: string | null;
    courtX: number | null;
    courtY: number | null;
    sequenceNumber: number;
    createdAt: string | null;
    voidedAt: string | null;
    correctionReason: string | null;
}

export interface LiveGamePlay {
    id: number;
    gamePeriodId: number;
    periodNumber: number;
    periodType: 'REGULATION' | 'OVERTIME';
    sequenceNumber: number;
    clockSeconds: number;
    scoreTeamABefore: number;
    scoreTeamBBefore: number;
    scoreTeamAAfter: number;
    scoreTeamBAfter: number;
    possessionBeforeGameTeamId: number | null;
    possessionAfterGameTeamId: number | null;
    createdAt: string | null;
    voidedAt: string | null;
    correctionReason: string | null;
    events: LiveGameEvent[];
}

export interface LiveGameData {
    id: number;
    gameNumber: string | null;
    competitionName: string | null;
    venue: string | null;
    court: string | null;
    gameMode: 'REGULAR' | 'TOURNAMENT';
    status: 'DRAFT' | 'READY' | 'LIVE' | 'PAUSED' | 'FINISHED';
    periodsCount: number;
    periodDurationSeconds: number;
    targetScore: number;
    overtimeTargetPoints: number;
    isOvertime: boolean;
    currentPeriodNumber: number;
    currentPeriodId: number | null;
    clockRemainingSeconds: number;
    clockRunning: boolean;
    clockUpdatedAt: string | null;
    serverNow: string;
    possessionGameTeamId: number | null;
    startedAt: string | null;
    finishedAt: string | null;
}

export interface LiveGameOutcome {
    status: string;
    can_finish: boolean;
    requires_overtime: boolean;
    winner_game_team_id: number | null;
    winner_side: 'A' | 'B' | null;
    score_a: number;
    score_b: number;
}

export interface StatsMetrics {
    pts: number;
    fgm: number;
    fga: number;
    fg_pct: number;
    one_pm: number;
    one_pa: number;
    one_p_pct: number;
    two_pm: number;
    two_pa: number;
    two_p_pct: number;
    ftm: number;
    fta: number;
    ft_pct: number;
    oreb: number;
    dreb: number;
    reb: number;
    ast: number;
    stl: number;
    to: number;
    pf: number;
    team_fouls?: number;
}

export interface LiveGameTeamStatistics {
    game_team_id: number;
    side: 'A' | 'B';
    team_name: string;
    short_name: string | null;
    stats: StatsMetrics;
}

export interface LiveGamePlayerStatistics {
    game_player_id: number;
    jersey_number: number | null;
    player_name: string;
    is_captain: boolean;
    is_starter: boolean;
    stats: StatsMetrics;
}

export interface LiveGameStatistics {
    game_id: number;
    teams: Record<string, LiveGameTeamStatistics>;
    players: Record<string, LiveGamePlayerStatistics[]>;
}

export interface ShotChartPoint {
    id: number;
    play_id: number;
    game_team_id: number | null;
    side: 'A' | 'B' | null;
    team_name: string;
    game_player_id: number | null;
    player_name: string;
    jersey_number: number | string | null;
    game_period_id: number | null;
    period_number: number;
    period_type: 'REGULATION' | 'OVERTIME';
    result: 'MADE' | 'MISSED';
    made: boolean;
    shot_value: number;
    points_awarded: number;
    court_x: number;
    court_y: number;
    zone: string;
}

export interface ShotZoneStats {
    zone: string;
    fga: number;
    fgm: number;
    fg_pct: number;
    points: number;
    points_per_fga: number;
}

export interface ShotChartSummary {
    total_located_shots: number;
    made_located_shots: number;
    missed_located_shots: number;
    overall_fg_pct: number;
    total_located_points: number;
    unlocated_shots_count: number;
    most_attempted_zone: string | null;
    highest_fg_pct_zone: string | null;
}

export interface ShotChartAnalytics {
    game_id: number;
    shots: ShotChartPoint[];
    zones: ShotZoneStats[];
    summary: ShotChartSummary;
}

export interface LiveGameEventPayload {
    event_role: EventRoleType;
    event_type: PrimaryActionType | null;
    event_subtype: string | null;
    game_team_id: number | null;
    game_player_id: number | null;
    related_game_player_id?: number | null;
    shot_value?: number | null;
    points_awarded?: number | null;
    result?: string | null;
    court_x?: number | null;
    court_y?: number | null;
    sequence_number?: number;
}
