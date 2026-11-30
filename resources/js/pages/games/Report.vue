<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Download,
    Play,
    Printer,
    Trophy,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import { exportCsv as exportReportCsv } from '@/actions/App/Http/Controllers/GameReportController';
import HalfCourtChart, {
    type ShotMarker,
} from '@/components/live-game/HalfCourtChart.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import {
    index as gamesIndex,
    live as liveGame,
    report as gameReport,
    show as showGame,
} from '@/routes/games';
import type {
    LiveGameOutcome,
    LiveGamePlayer,
    LiveGameStatistics,
    LiveGameTeam,
    ShotChartAnalytics,
    Team,
} from '@/types';

const props = defineProps<{
    game: {
        id: number;
        gameNumber: string | null;
        competitionName: string | null;
        tournamentName: string | null;
        gameMode: string;
        status: string;
        scheduledAt: string | null;
        startedAt: string | null;
        finishedAt: string | null;
        venue: string | null;
        city: string | null;
        court: string | null;
        periodsCount: number;
        isOvertime: boolean;
        targetScore: number;
    };
    teams: {
        A: LiveGameTeam | null;
        B: LiveGameTeam | null;
    };
    periods: Array<{
        id: number;
        periodNumber: number;
        periodType: 'REGULATION' | 'OVERTIME';
        status: string;
    }>;
    outcome: LiveGameOutcome;
    statistics: LiveGameStatistics;
    shotChart: ShotChartAnalytics;
    filters: {
        team_id: number | null;
        player_id: number | null;
        period_id: number | null;
    };
}>();

defineOptions({
    layout: (props: { currentTeam?: Team | null }) => ({
        breadcrumbs: [
            {
                title: 'Dashboard',
                href: props.currentTeam
                    ? dashboard(props.currentTeam.slug).url
                    : '/',
            },
            {
                title: 'Games',
                href: props.currentTeam
                    ? gamesIndex(props.currentTeam.slug).url
                    : '#',
            },
            { title: 'Statistics Report', href: '#' },
        ],
    }),
});

const teamFilter = ref<number | null>(props.filters.team_id);
const playerFilter = ref<number | null>(props.filters.player_id);
const periodFilter = ref<number | null>(props.filters.period_id);

const allTeams = computed(() =>
    [props.teams.A, props.teams.B].filter((t): t is LiveGameTeam => t !== null),
);

const availablePlayers = computed<LiveGamePlayer[]>(() => {
    if (teamFilter.value !== null) {
        return (
            allTeams.value.find((t) => t.id === teamFilter.value)?.players ?? []
        );
    }

    return allTeams.value.flatMap((t) => t.players);
});

const teamAStats = computed(() => props.statistics.teams?.A ?? null);
const teamBStats = computed(() => props.statistics.teams?.B ?? null);
const playersA = computed(() => props.statistics.players?.A ?? []);
const playersB = computed(() => props.statistics.players?.B ?? []);

const winnerName = computed(() => {
    if (props.outcome.winner_side === 'A') {
        return props.teams.A?.name ?? 'Team A';
    }
    if (props.outcome.winner_side === 'B') {
        return props.teams.B?.name ?? 'Team B';
    }

    return null;
});

const chartMarkers = computed<ShotMarker[]>(() =>
    props.shotChart.shots.map((shot) => ({
        id: shot.id,
        x: shot.court_x,
        y: shot.court_y,
        made: shot.made,
        shotValue: shot.shot_value,
        label: `${shot.player_name} • ${shot.result} (${shot.shot_value}PT) • ${shot.zone}`,
    })),
);

function formatPct(value: number): string {
    return `${Number(value ?? 0).toFixed(1)}%`;
}

function applyShotFilters(): void {
    if (
        playerFilter.value !== null &&
        !availablePlayers.value.some((p) => p.id === playerFilter.value)
    ) {
        playerFilter.value = null;
    }

    const query: Record<string, number> = {};
    if (teamFilter.value !== null) {
        query.team_id = teamFilter.value;
    }
    if (playerFilter.value !== null) {
        query.player_id = playerFilter.value;
    }
    if (periodFilter.value !== null) {
        query.period_id = periodFilter.value;
    }

    router.get(gameReport({ game: props.game.id }).url, query, {
        only: ['shotChart', 'filters'],
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

function csvDownloadUrl(
    type:
        | 'team-statistics'
        | 'player-box-score'
        | 'zone-statistics'
        | 'shot-data',
): string {
    const query: Record<string, string | number> = { type };
    if (
        (type === 'zone-statistics' || type === 'shot-data') &&
        teamFilter.value !== null
    ) {
        query.team_id = teamFilter.value;
    }
    if (
        (type === 'zone-statistics' || type === 'shot-data') &&
        playerFilter.value !== null
    ) {
        query.player_id = playerFilter.value;
    }
    if (
        (type === 'zone-statistics' || type === 'shot-data') &&
        periodFilter.value !== null
    ) {
        query.period_id = periodFilter.value;
    }

    return exportReportCsv({ game: props.game.id }, { query }).url;
}

function handlePrint(): void {
    if (typeof window !== 'undefined') {
        window.print();
    }
}
</script>

<template>
    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <Head
            :title="`Report: ${teams.A?.name ?? 'Team A'} vs ${teams.B?.name ?? 'Team B'}`"
        />

        <!-- Interactive Action Bar (Hidden when printing) -->
        <div
            class="flex flex-wrap items-center justify-between gap-3 print:hidden"
        >
            <div class="flex flex-wrap items-center gap-2">
                <Button as-child variant="outline" size="sm">
                    <Link :href="showGame({ game: game.id })">
                        <ArrowLeft class="size-3.5" />
                        Game Details
                    </Link>
                </Button>
                <Button as-child variant="outline" size="sm">
                    <Link :href="liveGame({ game: game.id })">
                        <Play class="size-3.5" />
                        Live Console
                    </Link>
                </Button>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <Button type="button" size="sm" @click="handlePrint">
                    <Printer class="size-3.5" />
                    Print Report
                </Button>
                <Button as-child variant="outline" size="sm">
                    <a :href="csvDownloadUrl('team-statistics')">
                        <Download class="size-3.5" />
                        Team CSV
                    </a>
                </Button>
                <Button as-child variant="outline" size="sm">
                    <a :href="csvDownloadUrl('player-box-score')">
                        <Download class="size-3.5" />
                        Player CSV
                    </a>
                </Button>
                <Button as-child variant="outline" size="sm">
                    <a :href="csvDownloadUrl('zone-statistics')">
                        <Download class="size-3.5" />
                        Zones CSV
                    </a>
                </Button>
                <Button as-child variant="outline" size="sm">
                    <a :href="csvDownloadUrl('shot-data')">
                        <Download class="size-3.5" />
                        Shots CSV
                    </a>
                </Button>
            </div>
        </div>

        <!-- A. Match Summary -->
        <div
            class="print-avoid-break rounded-xl border border-border bg-card p-5"
        >
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <Badge variant="outline">{{ game.gameMode }}</Badge>
                        <Badge variant="secondary">{{ game.status }}</Badge>
                        <Badge v-if="game.isOvertime" variant="outline">
                            Overtime
                        </Badge>
                        <span
                            v-if="game.gameNumber"
                            class="text-xs text-muted-foreground"
                        >
                            Game #{{ game.gameNumber }}
                        </span>
                    </div>
                    <h1 class="mt-2 text-2xl font-bold text-foreground">
                        {{ teams.A?.name ?? 'Team A' }}
                        <span class="mx-2 font-mono">
                            {{ teams.A?.finalScore ?? 0 }} –
                            {{ teams.B?.finalScore ?? 0 }}
                        </span>
                        {{ teams.B?.name ?? 'Team B' }}
                    </h1>
                    <p
                        v-if="game.competitionName || game.tournamentName"
                        class="mt-1 text-sm text-muted-foreground"
                    >
                        {{ game.tournamentName ?? game.competitionName }}
                        <span v-if="game.venue || game.court">
                            •
                            {{
                                [game.venue, game.court, game.city]
                                    .filter(Boolean)
                                    .join(', ')
                            }}
                        </span>
                    </p>
                </div>

                <div class="text-right text-xs text-muted-foreground">
                    <div
                        v-if="winnerName"
                        class="mb-1 inline-flex items-center gap-1.5 rounded-full bg-amber-500/15 px-3 py-1 font-semibold text-amber-700 dark:text-amber-300"
                    >
                        <Trophy class="size-3.5" />
                        Winner: {{ winnerName }}
                    </div>
                    <p v-if="game.finishedAt || game.startedAt || game.scheduledAt">
                        {{
                            new Date(
                                (game.finishedAt ??
                                    game.startedAt ??
                                    game.scheduledAt)!,
                            ).toLocaleString()
                        }}
                    </p>
                    <p>
                        Periods: {{ periods.length }} • Target:
                        {{ game.targetScore }} pts
                    </p>
                </div>
            </div>
        </div>

        <!-- B. Team Statistics -->
        <div
            v-if="teamAStats && teamBStats"
            class="print-avoid-break rounded-xl border border-border bg-card p-5"
        >
            <h2 class="mb-3 text-base font-semibold text-foreground">
                Team Statistics
            </h2>
            <div class="overflow-x-auto rounded-lg border border-border">
                <table class="w-full text-left text-xs">
                    <thead
                        class="bg-muted/50 text-[11px] text-muted-foreground"
                    >
                        <tr>
                            <th class="px-3 py-2 font-semibold">Team</th>
                            <th class="px-2 py-2 text-right font-semibold">PTS</th>
                            <th class="px-2 py-2 text-right font-semibold">FG</th>
                            <th class="px-2 py-2 text-right font-semibold">FG%</th>
                            <th class="px-2 py-2 text-right font-semibold">1PT</th>
                            <th class="px-2 py-2 text-right font-semibold">1P%</th>
                            <th class="px-2 py-2 text-right font-semibold">2PT</th>
                            <th class="px-2 py-2 text-right font-semibold">2P%</th>
                            <th class="px-2 py-2 text-right font-semibold">FT</th>
                            <th class="px-2 py-2 text-right font-semibold">FT%</th>
                            <th class="px-2 py-2 text-right font-semibold">OREB</th>
                            <th class="px-2 py-2 text-right font-semibold">DREB</th>
                            <th class="px-2 py-2 text-right font-semibold">REB</th>
                            <th class="px-2 py-2 text-right font-semibold">AST</th>
                            <th class="px-2 py-2 text-right font-semibold">STL</th>
                            <th class="px-2 py-2 text-right font-semibold">TO</th>
                            <th class="px-2 py-2 text-right font-semibold">PF</th>
                            <th class="px-2 py-2 text-right font-semibold">TF</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border tabular-nums">
                        <tr
                            v-for="(tStat, idx) in [teamAStats, teamBStats]"
                            :key="tStat.game_team_id"
                        >
                            <td class="px-3 py-2 font-semibold">
                                <span
                                    class="mr-2 inline-block size-2 rounded-full"
                                    :style="{
                                        backgroundColor:
                                            idx === 0
                                                ? teams.A?.primaryColor
                                                : teams.B?.primaryColor,
                                    }"
                                />
                                {{ tStat.team_name }}
                            </td>
                            <td class="px-2 py-2 text-right font-bold">
                                {{ tStat.stats.pts }}
                            </td>
                            <td class="px-2 py-2 text-right">
                                {{ tStat.stats.fgm }}/{{ tStat.stats.fga }}
                            </td>
                            <td class="px-2 py-2 text-right">
                                {{ formatPct(tStat.stats.fg_pct) }}
                            </td>
                            <td class="px-2 py-2 text-right">
                                {{ tStat.stats.one_pm }}/{{
                                    tStat.stats.one_pa
                                }}
                            </td>
                            <td class="px-2 py-2 text-right">
                                {{ formatPct(tStat.stats.one_p_pct) }}
                            </td>
                            <td class="px-2 py-2 text-right">
                                {{ tStat.stats.two_pm }}/{{
                                    tStat.stats.two_pa
                                }}
                            </td>
                            <td class="px-2 py-2 text-right">
                                {{ formatPct(tStat.stats.two_p_pct) }}
                            </td>
                            <td class="px-2 py-2 text-right">
                                {{ tStat.stats.ftm }}/{{ tStat.stats.fta }}
                            </td>
                            <td class="px-2 py-2 text-right">
                                {{ formatPct(tStat.stats.ft_pct) }}
                            </td>
                            <td class="px-2 py-2 text-right">
                                {{ tStat.stats.oreb }}
                            </td>
                            <td class="px-2 py-2 text-right">
                                {{ tStat.stats.dreb }}
                            </td>
                            <td class="px-2 py-2 text-right">
                                {{ tStat.stats.reb }}
                            </td>
                            <td class="px-2 py-2 text-right">
                                {{ tStat.stats.ast }}
                            </td>
                            <td class="px-2 py-2 text-right">
                                {{ tStat.stats.stl }}
                            </td>
                            <td class="px-2 py-2 text-right">
                                {{ tStat.stats.to }}
                            </td>
                            <td class="px-2 py-2 text-right">
                                {{ tStat.stats.pf }}
                            </td>
                            <td class="px-2 py-2 text-right">
                                {{ tStat.stats.team_fouls ?? 0 }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- C. 18-Column Player Box Score -->
        <div class="flex flex-col gap-4">
            <div
                v-for="(group, sideIdx) in [
                    { team: teams.A, teamStats: teamAStats, players: playersA },
                    { team: teams.B, teamStats: teamBStats, players: playersB },
                ]"
                :key="sideIdx"
                class="print-avoid-break rounded-xl border border-border bg-card p-5"
            >
                <h2 class="mb-3 text-base font-semibold text-foreground">
                    {{ group.team?.name ?? `Team ${sideIdx === 0 ? 'A' : 'B'}` }}
                    — Player Box Score
                </h2>
                <div class="overflow-x-auto rounded-lg border border-border">
                    <table class="w-full text-left text-xs">
                        <thead
                            class="bg-muted/40 text-[11px] text-muted-foreground"
                        >
                            <tr>
                                <th class="px-2.5 py-2 font-semibold">#</th>
                                <th class="px-2.5 py-2 font-semibold">Player</th>
                                <th class="px-1.5 py-2 text-right font-semibold">PTS</th>
                                <th class="px-1.5 py-2 text-right font-semibold">FGM/A</th>
                                <th class="px-1.5 py-2 text-right font-semibold">FG%</th>
                                <th class="px-1.5 py-2 text-right font-semibold">1PM/A</th>
                                <th class="px-1.5 py-2 text-right font-semibold">1P%</th>
                                <th class="px-1.5 py-2 text-right font-semibold">2PM/A</th>
                                <th class="px-1.5 py-2 text-right font-semibold">2P%</th>
                                <th class="px-1.5 py-2 text-right font-semibold">FTM/A</th>
                                <th class="px-1.5 py-2 text-right font-semibold">FT%</th>
                                <th class="px-1.5 py-2 text-right font-semibold">OREB</th>
                                <th class="px-1.5 py-2 text-right font-semibold">DREB</th>
                                <th class="px-1.5 py-2 text-right font-semibold">REB</th>
                                <th class="px-1.5 py-2 text-right font-semibold">AST</th>
                                <th class="px-1.5 py-2 text-right font-semibold">STL</th>
                                <th class="px-1.5 py-2 text-right font-semibold">TO</th>
                                <th class="px-1.5 py-2 text-right font-semibold">PF</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border tabular-nums">
                            <tr
                                v-for="p in group.players"
                                :key="p.game_player_id"
                            >
                                <td class="px-2.5 py-2 font-mono">
                                    {{ p.jersey_number ?? '•' }}
                                </td>
                                <td class="px-2.5 py-2 font-medium whitespace-nowrap">
                                    {{ p.player_name }}
                                </td>
                                <td class="px-1.5 py-2 text-right font-bold">
                                    {{ p.stats.pts }}
                                </td>
                                <td class="px-1.5 py-2 text-right">
                                    {{ p.stats.fgm }}/{{ p.stats.fga }}
                                </td>
                                <td class="px-1.5 py-2 text-right">
                                    {{ formatPct(p.stats.fg_pct) }}
                                </td>
                                <td class="px-1.5 py-2 text-right">
                                    {{ p.stats.one_pm }}/{{ p.stats.one_pa }}
                                </td>
                                <td class="px-1.5 py-2 text-right">
                                    {{ formatPct(p.stats.one_p_pct) }}
                                </td>
                                <td class="px-1.5 py-2 text-right">
                                    {{ p.stats.two_pm }}/{{ p.stats.two_pa }}
                                </td>
                                <td class="px-1.5 py-2 text-right">
                                    {{ formatPct(p.stats.two_p_pct) }}
                                </td>
                                <td class="px-1.5 py-2 text-right">
                                    {{ p.stats.ftm }}/{{ p.stats.fta }}
                                </td>
                                <td class="px-1.5 py-2 text-right">
                                    {{ formatPct(p.stats.ft_pct) }}
                                </td>
                                <td class="px-1.5 py-2 text-right">
                                    {{ p.stats.oreb }}
                                </td>
                                <td class="px-1.5 py-2 text-right">
                                    {{ p.stats.dreb }}
                                </td>
                                <td class="px-1.5 py-2 text-right">
                                    {{ p.stats.reb }}
                                </td>
                                <td class="px-1.5 py-2 text-right">
                                    {{ p.stats.ast }}
                                </td>
                                <td class="px-1.5 py-2 text-right">
                                    {{ p.stats.stl }}
                                </td>
                                <td class="px-1.5 py-2 text-right">
                                    {{ p.stats.to }}
                                </td>
                                <td class="px-1.5 py-2 text-right">
                                    {{ p.stats.pf }}
                                </td>
                            </tr>
                            <tr
                                v-if="group.teamStats"
                                class="bg-muted/30 font-semibold"
                            >
                                <td class="px-2.5 py-2">—</td>
                                <td class="px-2.5 py-2">Team Totals</td>
                                <td class="px-1.5 py-2 text-right">
                                    {{ group.teamStats.stats.pts }}
                                </td>
                                <td class="px-1.5 py-2 text-right">
                                    {{ group.teamStats.stats.fgm }}/{{
                                        group.teamStats.stats.fga
                                    }}
                                </td>
                                <td class="px-1.5 py-2 text-right">
                                    {{ formatPct(group.teamStats.stats.fg_pct) }}
                                </td>
                                <td class="px-1.5 py-2 text-right">
                                    {{ group.teamStats.stats.one_pm }}/{{
                                        group.teamStats.stats.one_pa
                                    }}
                                </td>
                                <td class="px-1.5 py-2 text-right">
                                    {{
                                        formatPct(
                                            group.teamStats.stats.one_p_pct,
                                        )
                                    }}
                                </td>
                                <td class="px-1.5 py-2 text-right">
                                    {{ group.teamStats.stats.two_pm }}/{{
                                        group.teamStats.stats.two_pa
                                    }}
                                </td>
                                <td class="px-1.5 py-2 text-right">
                                    {{
                                        formatPct(
                                            group.teamStats.stats.two_p_pct,
                                        )
                                    }}
                                </td>
                                <td class="px-1.5 py-2 text-right">
                                    {{ group.teamStats.stats.ftm }}/{{
                                        group.teamStats.stats.fta
                                    }}
                                </td>
                                <td class="px-1.5 py-2 text-right">
                                    {{ formatPct(group.teamStats.stats.ft_pct) }}
                                </td>
                                <td class="px-1.5 py-2 text-right">
                                    {{ group.teamStats.stats.oreb }}
                                </td>
                                <td class="px-1.5 py-2 text-right">
                                    {{ group.teamStats.stats.dreb }}
                                </td>
                                <td class="px-1.5 py-2 text-right">
                                    {{ group.teamStats.stats.reb }}
                                </td>
                                <td class="px-1.5 py-2 text-right">
                                    {{ group.teamStats.stats.ast }}
                                </td>
                                <td class="px-1.5 py-2 text-right">
                                    {{ group.teamStats.stats.stl }}
                                </td>
                                <td class="px-1.5 py-2 text-right">
                                    {{ group.teamStats.stats.to }}
                                </td>
                                <td class="px-1.5 py-2 text-right">
                                    {{ group.teamStats.stats.pf }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- D & E. Shot Chart Analytics & 7-Zone Comparison -->
        <div
            class="print-page-break print-avoid-break grid grid-cols-1 gap-6 lg:grid-cols-12"
        >
            <div class="flex flex-col gap-4 rounded-xl border border-border bg-card p-5 lg:col-span-6">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="text-base font-semibold text-foreground">
                            Shot Chart Analytics
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            {{ shotChart.summary.total_located_shots }} located
                            shots •
                            {{ shotChart.summary.unlocated_shots_count }}
                            without coordinates
                        </p>
                    </div>
                </div>

                <!-- Filters (Hidden on print) -->
                <div class="flex flex-wrap items-center gap-2 print:hidden">
                    <select
                        v-model="teamFilter"
                        class="h-8 rounded-md border border-input bg-background px-2.5 text-xs"
                        @change="applyShotFilters"
                    >
                        <option :value="null">All Teams</option>
                        <option
                            v-for="t in allTeams"
                            :key="t.id"
                            :value="t.id"
                        >
                            {{ t.name }}
                        </option>
                    </select>

                    <select
                        v-model="playerFilter"
                        class="h-8 rounded-md border border-input bg-background px-2.5 text-xs"
                        @change="applyShotFilters"
                    >
                        <option :value="null">All Players</option>
                        <option
                            v-for="p in availablePlayers"
                            :key="p.id"
                            :value="p.id"
                        >
                            #{{ p.jerseyNumber ?? '•' }} {{ p.name }}
                        </option>
                    </select>

                    <select
                        v-model="periodFilter"
                        class="h-8 rounded-md border border-input bg-background px-2.5 text-xs"
                        @change="applyShotFilters"
                    >
                        <option :value="null">All Periods</option>
                        <option
                            v-for="per in periods"
                            :key="per.id"
                            :value="per.id"
                        >
                            {{
                                per.periodType === 'OVERTIME'
                                    ? `OT${Math.max(1, per.periodNumber - 1)}`
                                    : `Period ${per.periodNumber}`
                            }}
                        </option>
                    </select>
                </div>

                <div
                    v-if="shotChart.summary.total_located_shots === 0"
                    class="rounded-lg border border-dashed border-border py-10 text-center text-xs text-muted-foreground"
                >
                    No shot coordinates recorded for the selected filter.
                </div>

                <HalfCourtChart
                    v-else
                    :selected-x="null"
                    :selected-y="null"
                    :shots="chartMarkers"
                    :interactive="false"
                />
            </div>

            <div class="flex flex-col gap-4 rounded-xl border border-border bg-card p-5 lg:col-span-6">
                <h2 class="text-base font-semibold text-foreground">
                    7-Zone Comparison & Summary
                </h2>

                <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-3">
                    <div class="rounded-lg border border-border p-2.5 text-xs">
                        <p class="text-[11px] text-muted-foreground">
                            Located Made / Miss
                        </p>
                        <p class="font-bold">
                            {{ shotChart.summary.made_located_shots }} /
                            {{ shotChart.summary.missed_located_shots }}
                        </p>
                    </div>
                    <div class="rounded-lg border border-border p-2.5 text-xs">
                        <p class="text-[11px] text-muted-foreground">
                            Located FG%
                        </p>
                        <p class="font-bold">
                            {{ formatPct(shotChart.summary.overall_fg_pct) }}
                        </p>
                    </div>
                    <div class="rounded-lg border border-border p-2.5 text-xs">
                        <p class="text-[11px] text-muted-foreground">
                            Located Points
                        </p>
                        <p class="font-bold">
                            {{ shotChart.summary.total_located_points }} PTS
                        </p>
                    </div>
                    <div class="rounded-lg border border-border p-2.5 text-xs">
                        <p class="text-[11px] text-muted-foreground">
                            Most Attempted
                        </p>
                        <p class="truncate font-bold">
                            {{ shotChart.summary.most_attempted_zone ?? '—' }}
                        </p>
                    </div>
                    <div class="rounded-lg border border-border p-2.5 text-xs">
                        <p class="text-[11px] text-muted-foreground">
                            Highest FG%
                        </p>
                        <p class="truncate font-bold">
                            {{ shotChart.summary.highest_fg_pct_zone ?? '—' }}
                        </p>
                    </div>
                    <div class="rounded-lg border border-border p-2.5 text-xs">
                        <p class="text-[11px] text-muted-foreground">
                            No Coordinates
                        </p>
                        <p class="font-bold">
                            {{ shotChart.summary.unlocated_shots_count }} shots
                        </p>
                    </div>
                </div>

                <div class="overflow-x-auto rounded-lg border border-border">
                    <table class="w-full text-left text-xs">
                        <thead
                            class="bg-muted/40 text-[11px] text-muted-foreground"
                        >
                            <tr>
                                <th class="px-3 py-2 font-semibold">Zone</th>
                                <th class="px-2 py-2 text-right font-semibold">
                                    FGA
                                </th>
                                <th class="px-2 py-2 text-right font-semibold">
                                    FGM
                                </th>
                                <th class="px-2 py-2 text-right font-semibold">
                                    FG%
                                </th>
                                <th class="px-2 py-2 text-right font-semibold">
                                    Points
                                </th>
                                <th class="px-2 py-2 text-right font-semibold">
                                    Pts/FGA
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border tabular-nums">
                            <tr v-for="zone in shotChart.zones" :key="zone.zone">
                                <td class="px-3 py-2 font-medium">
                                    {{ zone.zone }}
                                </td>
                                <td class="px-2 py-2 text-right">
                                    {{ zone.fga }}
                                </td>
                                <td class="px-2 py-2 text-right">
                                    {{ zone.fgm }}
                                </td>
                                <td class="px-2 py-2 text-right">
                                    {{ formatPct(zone.fg_pct) }}
                                </td>
                                <td class="px-2 py-2 text-right">
                                    {{ zone.points }}
                                </td>
                                <td class="px-2 py-2 text-right">
                                    {{ zone.points_per_fga.toFixed(2) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</template>
