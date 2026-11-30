<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Download,
    MapPin,
    Play,
    Printer,
    Target,
    Trophy,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import { exportCsv as exportReportCsv } from '@/actions/App/Http/Controllers/GameReportController';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import ShotZoneCourt from '@/components/live-game/ShotZoneCourt.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import {
    index as gamesIndex,
    live as liveGame,
    report as gameReport,
    shotZoneReport,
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
        officials?: Array<{
            id: number;
            name: string;
            role: string;
            shirtNumber: string | null;
        }>;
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
    matchComparison: {
        scoring_breakdown: Array<{
            label: string;
            team_a: number;
            team_b: number;
        }>;
        game_performance: Array<{
            label: string;
            team_a?: number;
            team_b?: number;
            value?: number;
        }>;
    };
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
            { title: 'Official Match Report', href: '#' },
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

const analysisScopeLabel = computed(() => {
    if (playerFilter.value !== null) {
        const p = availablePlayers.value.find(
            (item) => item.id === playerFilter.value,
        );
        return p
            ? `#${p.jerseyNumber ?? '•'} ${p.name}`
            : 'Individual Player';
    }
    if (teamFilter.value !== null) {
        const t = allTeams.value.find((item) => item.id === teamFilter.value);
        return t?.name ?? 'Selected Team';
    }

    return 'All Players';
});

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
    <div class="flex flex-1 flex-col gap-5 p-4 md:p-6">
        <Head
            :title="`Official Match Report: ${teams.A?.name ?? 'Team A'} vs ${teams.B?.name ?? 'Team B'}`"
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
                <Button as-child variant="outline" size="sm">
                    <Link
                        :href="
                            shotZoneReport(
                                {},
                                { query: { game_id: game.id } },
                            )
                        "
                    >
                        <Target class="size-3.5" />
                        Shot Zone Report
                    </Link>
                </Button>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <Button type="button" size="sm" @click="handlePrint">
                    <Printer class="size-3.5" />
                    Print Match Report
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

        <!-- A & B. Official Match Report Header & Prominent Result -->
        <div
            class="print-avoid-break rounded-xl border border-border bg-card p-5"
        >
            <div
                class="flex flex-wrap items-start justify-between gap-4 border-b border-border pb-4"
            >
                <div class="flex items-center gap-3">
                    <div
                        class="flex size-10 items-center justify-center rounded-lg bg-primary text-primary-foreground"
                    >
                        <AppLogoIcon class="size-6 fill-current" />
                    </div>
                    <div>
                        <p
                            class="text-xs font-bold tracking-wider text-muted-foreground uppercase"
                        >
                            HoopLytic • Official Match Statistics Report
                        </p>
                        <h1 class="text-lg font-bold text-foreground">
                            {{
                                game.tournamentName ??
                                game.competitionName ??
                                '3x3 Basketball Match'
                            }}
                            <span
                                v-if="game.gameNumber"
                                class="text-sm font-normal text-muted-foreground"
                            >
                                • Game #{{ game.gameNumber }}
                            </span>
                        </h1>
                    </div>
                </div>

                <div class="text-right text-xs text-muted-foreground">
                    <div class="flex items-center justify-end gap-1.5">
                        <Badge variant="outline">{{ game.gameMode }}</Badge>
                        <Badge variant="secondary">{{ game.status }}</Badge>
                        <Badge v-if="game.isOvertime" variant="outline">
                            OT
                        </Badge>
                    </div>
                    <p
                        v-if="
                            game.finishedAt ||
                            game.startedAt ||
                            game.scheduledAt
                        "
                        class="mt-1"
                    >
                        {{
                            new Date(
                                (game.finishedAt ??
                                    game.startedAt ??
                                    game.scheduledAt)!,
                            ).toLocaleString()
                        }}
                    </p>
                    <p
                        v-if="game.venue || game.court"
                        class="mt-0.5 inline-flex items-center gap-1"
                    >
                        <MapPin class="size-3" />
                        {{
                            [game.venue, game.court, game.city]
                                .filter(Boolean)
                                .join(', ')
                        }}
                    </p>
                </div>
            </div>

            <!-- Prominent Scoreline: TEAM A — SCORE — TEAM B -->
            <div
                class="my-4 grid grid-cols-[1fr_auto_1fr] items-center gap-4 rounded-lg bg-muted/40 px-4 py-3"
            >
                <div class="flex items-center gap-2.5">
                    <span
                        class="h-8 w-1.5 rounded-full"
                        :style="{
                            backgroundColor:
                                teams.A?.primaryColor ?? '#2563eb',
                        }"
                    />
                    <span class="text-lg font-bold text-foreground sm:text-xl">
                        {{ teams.A?.name ?? 'Team A' }}
                    </span>
                </div>

                <div class="text-center">
                    <div
                        class="font-mono text-2xl font-extrabold tracking-tight tabular-nums sm:text-3xl"
                    >
                        {{ teams.A?.finalScore ?? 0 }} —
                        {{ teams.B?.finalScore ?? 0 }}
                    </div>
                    <div
                        v-if="winnerName"
                        class="mt-1 inline-flex items-center gap-1 text-[11px] font-semibold text-amber-700 dark:text-amber-300"
                    >
                        <Trophy class="size-3" />
                        Winner: {{ winnerName }}
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2.5 text-right">
                    <span class="text-lg font-bold text-foreground sm:text-xl">
                        {{ teams.B?.name ?? 'Team B' }}
                    </span>
                    <span
                        class="h-8 w-1.5 rounded-full"
                        :style="{
                            backgroundColor:
                                teams.B?.primaryColor ?? '#dc2626',
                        }"
                    />
                </div>
            </div>

            <!-- Officials -->
            <div
                v-if="game.officials && game.officials.length > 0"
                class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted-foreground"
            >
                <span class="font-semibold text-foreground">Officials:</span>
                <span v-for="off in game.officials" :key="off.id">
                    {{ off.role }}: {{ off.name }}
                </span>
            </div>
        </div>

        <!-- C & D. Team A & Team B Formal 18-Column Player Box Scores + Team Totals -->
        <div class="flex flex-col gap-4">
            <div
                v-for="(group, sideIdx) in [
                    {
                        team: teams.A,
                        teamStats: teamAStats,
                        players: playersA,
                    },
                    {
                        team: teams.B,
                        teamStats: teamBStats,
                        players: playersB,
                    },
                ]"
                :key="sideIdx"
                class="print-avoid-break rounded-xl border border-border bg-card p-4"
            >
                <div class="mb-2 flex items-center justify-between">
                    <h2
                        class="flex items-center gap-2 text-sm font-bold text-foreground uppercase"
                    >
                        <span
                            class="size-2.5 rounded-full"
                            :style="{
                                backgroundColor:
                                    group.team?.primaryColor ?? '#64748b',
                            }"
                        />
                        {{
                            group.team?.name ??
                            `Team ${sideIdx === 0 ? 'A' : 'B'}`
                        }}
                    </h2>
                    <span
                        v-if="group.teamStats"
                        class="text-xs text-muted-foreground"
                    >
                        Team Fouls:
                        {{ group.teamStats.stats.team_fouls ?? 0 }}
                    </span>
                </div>

                <div class="overflow-x-auto rounded-lg border border-border">
                    <table class="w-full text-left text-[11px]">
                        <thead class="bg-muted/50 text-muted-foreground">
                            <tr class="border-b border-border">
                                <th rowspan="2" class="px-2 py-1.5 font-semibold">
                                    No.
                                </th>
                                <th rowspan="2" class="px-2 py-1.5 font-semibold">
                                    Player
                                </th>
                                <th
                                    colspan="2"
                                    class="border-l border-border px-1.5 py-1 text-center font-semibold"
                                >
                                    2 Points
                                </th>
                                <th
                                    colspan="2"
                                    class="border-l border-border px-1.5 py-1 text-center font-semibold"
                                >
                                    1 Point
                                </th>
                                <th
                                    colspan="2"
                                    class="border-l border-border px-1.5 py-1 text-center font-semibold"
                                >
                                    Free Throws
                                </th>
                                <th
                                    colspan="3"
                                    class="border-l border-border px-1.5 py-1 text-center font-semibold"
                                >
                                    Rebounds
                                </th>
                                <th
                                    rowspan="2"
                                    class="border-l border-border px-1.5 py-1.5 text-right font-semibold"
                                >
                                    AST
                                </th>
                                <th
                                    rowspan="2"
                                    class="px-1.5 py-1.5 text-right font-semibold"
                                >
                                    TO
                                </th>
                                <th
                                    rowspan="2"
                                    class="px-1.5 py-1.5 text-right font-semibold"
                                >
                                    STL
                                </th>
                                <th
                                    rowspan="2"
                                    class="px-1.5 py-1.5 text-right font-semibold"
                                >
                                    PF
                                </th>
                                <th
                                    rowspan="2"
                                    class="border-l border-border px-1.5 py-1.5 text-right font-semibold"
                                >
                                    FG
                                </th>
                                <th
                                    rowspan="2"
                                    class="px-1.5 py-1.5 text-right font-semibold"
                                >
                                    FG%
                                </th>
                                <th
                                    rowspan="2"
                                    class="border-l border-border px-2 py-1.5 text-right font-bold"
                                >
                                    PTS
                                </th>
                            </tr>
                            <tr class="border-b border-border text-[10px]">
                                <th class="border-l border-border px-1.5 py-1 text-right">
                                    M/A
                                </th>
                                <th class="px-1.5 py-1 text-right">%</th>
                                <th class="border-l border-border px-1.5 py-1 text-right">
                                    M/A
                                </th>
                                <th class="px-1.5 py-1 text-right">%</th>
                                <th class="border-l border-border px-1.5 py-1 text-right">
                                    M/A
                                </th>
                                <th class="px-1.5 py-1 text-right">%</th>
                                <th class="border-l border-border px-1.5 py-1 text-right">
                                    OR
                                </th>
                                <th class="px-1.5 py-1 text-right">DR</th>
                                <th class="px-1.5 py-1 text-right">TOT</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border tabular-nums">
                            <tr
                                v-for="p in group.players"
                                :key="p.game_player_id"
                            >
                                <td class="px-2 py-1.5 font-mono">
                                    {{ p.jersey_number ?? '•' }}
                                </td>
                                <td
                                    class="px-2 py-1.5 font-medium whitespace-nowrap"
                                >
                                    {{ p.player_name }}
                                    <span
                                        v-if="p.is_captain"
                                        class="text-[10px] text-muted-foreground"
                                    >
                                        (C)
                                    </span>
                                </td>
                                <td class="border-l border-border px-1.5 py-1.5 text-right">
                                    {{ p.stats.two_pm }}/{{ p.stats.two_pa }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{ formatPct(p.stats.two_p_pct) }}
                                </td>
                                <td class="border-l border-border px-1.5 py-1.5 text-right">
                                    {{ p.stats.one_pm }}/{{ p.stats.one_pa }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{ formatPct(p.stats.one_p_pct) }}
                                </td>
                                <td class="border-l border-border px-1.5 py-1.5 text-right">
                                    {{ p.stats.ftm }}/{{ p.stats.fta }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{ formatPct(p.stats.ft_pct) }}
                                </td>
                                <td class="border-l border-border px-1.5 py-1.5 text-right">
                                    {{ p.stats.oreb }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{ p.stats.dreb }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right font-semibold">
                                    {{ p.stats.reb }}
                                </td>
                                <td class="border-l border-border px-1.5 py-1.5 text-right">
                                    {{ p.stats.ast }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{ p.stats.to }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{ p.stats.stl }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{ p.stats.pf }}
                                </td>
                                <td class="border-l border-border px-1.5 py-1.5 text-right">
                                    {{ p.stats.fgm }}/{{ p.stats.fga }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{ formatPct(p.stats.fg_pct) }}
                                </td>
                                <td class="border-l border-border px-2 py-1.5 text-right font-bold">
                                    {{ p.stats.pts }}
                                </td>
                            </tr>

                            <!-- Team Totals -->
                            <tr
                                v-if="group.teamStats"
                                class="bg-muted/40 font-bold"
                            >
                                <td class="px-2 py-1.5">—</td>
                                <td class="px-2 py-1.5">Team Totals</td>
                                <td class="border-l border-border px-1.5 py-1.5 text-right">
                                    {{ group.teamStats.stats.two_pm }}/{{
                                        group.teamStats.stats.two_pa
                                    }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{
                                        formatPct(
                                            group.teamStats.stats.two_p_pct,
                                        )
                                    }}
                                </td>
                                <td class="border-l border-border px-1.5 py-1.5 text-right">
                                    {{ group.teamStats.stats.one_pm }}/{{
                                        group.teamStats.stats.one_pa
                                    }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{
                                        formatPct(
                                            group.teamStats.stats.one_p_pct,
                                        )
                                    }}
                                </td>
                                <td class="border-l border-border px-1.5 py-1.5 text-right">
                                    {{ group.teamStats.stats.ftm }}/{{
                                        group.teamStats.stats.fta
                                    }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{
                                        formatPct(group.teamStats.stats.ft_pct)
                                    }}
                                </td>
                                <td class="border-l border-border px-1.5 py-1.5 text-right">
                                    {{ group.teamStats.stats.oreb }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{ group.teamStats.stats.dreb }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{ group.teamStats.stats.reb }}
                                </td>
                                <td class="border-l border-border px-1.5 py-1.5 text-right">
                                    {{ group.teamStats.stats.ast }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{ group.teamStats.stats.to }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{ group.teamStats.stats.stl }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{ group.teamStats.stats.pf }}
                                </td>
                                <td class="border-l border-border px-1.5 py-1.5 text-right">
                                    {{ group.teamStats.stats.fgm }}/{{
                                        group.teamStats.stats.fga
                                    }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{
                                        formatPct(group.teamStats.stats.fg_pct)
                                    }}
                                </td>
                                <td class="border-l border-border px-2 py-1.5 text-right">
                                    {{ group.teamStats.stats.pts }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- F. Match Comparison (Scoring Breakdown & Game Performance) -->
        <div
            class="print-avoid-break grid grid-cols-1 gap-4 md:grid-cols-2"
        >
            <div class="rounded-xl border border-border bg-card p-4">
                <h2 class="mb-2.5 text-sm font-bold text-foreground uppercase">
                    Scoring Breakdown
                </h2>
                <table class="w-full text-xs">
                    <thead class="border-b border-border text-muted-foreground">
                        <tr>
                            <th class="py-1.5 text-left font-semibold">Metric</th>
                            <th class="py-1.5 text-right font-semibold">
                                {{ teams.A?.shortName || teams.A?.name || 'A' }}
                            </th>
                            <th class="py-1.5 text-right font-semibold">
                                {{ teams.B?.shortName || teams.B?.name || 'B' }}
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border tabular-nums">
                        <tr
                            v-for="row in matchComparison.scoring_breakdown"
                            :key="row.label"
                        >
                            <td class="py-1.5 font-medium">{{ row.label }}</td>
                            <td class="py-1.5 text-right font-semibold">
                                {{ row.team_a }}
                            </td>
                            <td class="py-1.5 text-right font-semibold">
                                {{ row.team_b }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="rounded-xl border border-border bg-card p-4">
                <h2 class="mb-2.5 text-sm font-bold text-foreground uppercase">
                    Game Performance
                </h2>
                <table class="w-full text-xs">
                    <thead class="border-b border-border text-muted-foreground">
                        <tr>
                            <th class="py-1.5 text-left font-semibold">Metric</th>
                            <th class="py-1.5 text-right font-semibold">
                                {{ teams.A?.shortName || teams.A?.name || 'A' }}
                            </th>
                            <th class="py-1.5 text-right font-semibold">
                                {{ teams.B?.shortName || teams.B?.name || 'B' }}
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border tabular-nums">
                        <tr
                            v-for="row in matchComparison.game_performance"
                            :key="row.label"
                        >
                            <td class="py-1.5 font-medium">{{ row.label }}</td>
                            <template v-if="row.value !== undefined">
                                <td
                                    colspan="2"
                                    class="py-1.5 text-right font-semibold"
                                >
                                    {{ row.value }}
                                </td>
                            </template>
                            <template v-else>
                                <td class="py-1.5 text-right font-semibold">
                                    {{ row.team_a ?? 0 }}
                                </td>
                                <td class="py-1.5 text-right font-semibold">
                                    {{ row.team_b ?? 0 }}
                                </td>
                            </template>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- G. Shot Zone Performance Summary -->
        <div
            class="print-page-break print-avoid-break rounded-xl border border-border bg-card p-5"
        >
            <div
                class="mb-4 flex flex-wrap items-center justify-between gap-3 border-b border-border pb-3"
            >
                <div>
                    <h2 class="text-base font-bold text-foreground">
                        Shot Zone Performance Report — {{ analysisScopeLabel }}
                    </h2>
                    <p class="text-xs text-muted-foreground">
                        {{ shotChart.summary.total_located_shots }} located
                        shots • {{ shotChart.summary.unlocated_shots_count }}
                        without coordinates
                    </p>
                </div>

                <!-- Mode / Filter Controls (Hidden on print) -->
                <div class="flex flex-wrap items-center gap-2 print:hidden">
                    <select
                        v-model="teamFilter"
                        class="h-8 rounded-md border border-input bg-background px-2.5 text-xs"
                        @change="applyShotFilters"
                    >
                        <option :value="null">All Players</option>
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
                        <option :value="null">Individual Player: All</option>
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
            </div>

            <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
                <div class="lg:col-span-6">
                    <ShotZoneCourt
                        :zones="shotChart.zones"
                        :shots="shotChart.shots"
                        :show-shot-markers="true"
                    />
                </div>

                <div class="flex flex-col gap-4 lg:col-span-6">
                    <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-3">
                        <div class="rounded-lg border border-border p-2.5 text-xs">
                            <p class="text-[11px] text-muted-foreground">
                                Made / Missed
                            </p>
                            <p class="font-bold">
                                {{ shotChart.summary.made_located_shots }} /
                                {{ shotChart.summary.missed_located_shots }}
                            </p>
                        </div>
                        <div class="rounded-lg border border-border p-2.5 text-xs">
                            <p class="text-[11px] text-muted-foreground">
                                Overall FG%
                            </p>
                            <p class="font-bold">
                                {{
                                    formatPct(shotChart.summary.overall_fg_pct)
                                }}
                            </p>
                        </div>
                        <div class="rounded-lg border border-border p-2.5 text-xs">
                            <p class="text-[11px] text-muted-foreground">
                                Most Attempted
                            </p>
                            <p class="truncate font-bold">
                                {{
                                    shotChart.summary.most_attempted_zone ?? '—'
                                }}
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
                                <tr
                                    v-for="zone in shotChart.zones"
                                    :key="zone.zone"
                                >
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
    </div>
</template>
