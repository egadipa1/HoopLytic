export type DashboardTeamSnapshot = {
    id: number;
    name: string;
    shortName: string | null;
    color: string;
    score: number;
};

export type DashboardGameSummary = {
    id: number;
    gameNumber: string | null;
    competitionName: string | null;
    venue: string | null;
    court: string | null;
    status: 'DRAFT' | 'READY' | 'LIVE' | 'PAUSED' | 'FINISHED' | 'CANCELLED';
    gameMode: 'REGULAR' | 'TOURNAMENT';
    currentPeriodNumber: number;
    clockRemainingSeconds: number;
    clockRunning: boolean;
    targetScore: number;
    isOvertime: boolean;
    scheduledAt: string | null;
    startedAt: string | null;
    finishedAt: string | null;
    teamA: DashboardTeamSnapshot | null;
    teamB: DashboardTeamSnapshot | null;
};

export type DashboardTournamentSummary = {
    id: number;
    name: string;
    status: 'DRAFT' | 'ONGOING' | 'COMPLETED' | 'ARCHIVED';
    startDate: string | null;
    endDate: string | null;
    venue: string | null;
    teamsCount: number;
    gamesCount: number;
};

export type DashboardSummary = {
    games: {
        total: number;
        live: number;
        paused: number;
        ready: number;
        draft: number;
        finished: number;
    };
    teamsCount: number;
    playersCount: number;
    officialsCount: number;
    tournaments: {
        total: number;
        ongoing: number;
        draft: number;
        completed: number;
    };
};
