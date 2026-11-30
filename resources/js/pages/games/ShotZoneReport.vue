<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Download,
    FileText,
    Filter,
    Printer,
    Target,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import { exportCsv as exportReportCsv } from '@/actions/App/Http/Controllers/GameReportController';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import ShotZoneCourt from '@/components/live-game/ShotZoneCourt.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    index as gamesIndex,
    report as gameReport,
    shotZoneReport,
} from '@/routes/games';
import type {
    ShotChartAnalytics,
    ShotChartPoint,
    ShotZoneStats,
} from '@/types';

interface GameSummaryOption {
    id: number;
    competitionName: string;
    status: string;
    teamAName: string;
    teamBName: string;
    scoreA: number;
    scoreB: number;
}

const props = defineProps<{
    games: GameSummaryOption[];
    selectedGameIds: number[];
    shotChart: ShotChartAnalytics & { games_count?: number };
}>();

const ZONE_ORDER = [
    'Restricted Area',
    'Left Paint',
    'Right Paint',
    'Left Wing',
    'Right Wing',
    'Top of Key',
    'Beyond Arc',
];

const pendingGameIds = ref<number[]>([...props.selectedGameIds]);
const analysisMode = ref<'all' | 'team_a' | 'team_b' | 'player'>('all');
const selectedPlayerKey = ref<string>('');
const selectedPeriod = ref<string>('all');
const showShotMarkers = ref<boolean>(true);

const selectedGames = computed(() =>
    props.games.filter((g) => props.selectedGameIds.includes(g.id)),
);

const singleSelectedGame = computed(() =>
    selectedGames.value.length === 1 ? selectedGames.value[0] : null,
);

const playerOptions = computed(() => {
    const map = new Map<
        string,
        { key: string; label: string; teamName: string }
    >();

    for (const shot of props.shotChart.shots) {
        const key = `${shot.team_name}::${shot.player_name}::${shot.jersey_number ?? ''}`;
        if (!map.has(key)) {
            const jerseyPrefix =
                shot.jersey_number !== null && shot.jersey_number !== ''
                    ? `#${shot.jersey_number} `
                    : '';
            map.set(key, {
                key,
                label: `${jerseyPrefix}${shot.player_name} (${shot.team_name})`,
                teamName: shot.team_name,
            });
        }
    }

    return Array.from(map.values()).sort((a, b) =>
        a.label.localeCompare(b.label),
    );
});

const periodOptions = computed(() => {
    const set = new Set<string>();
    for (const shot of props.shotChart.shots) {
        const label =
            shot.period_type === 'OVERTIME'
                ? `OT${Math.max(1, shot.period_number - 1)}`
                : `P${shot.period_number}`;
        set.add(label);
    }
    return Array.from(set).sort();
});

function formatShotPeriod(shot: ShotChartPoint): string {
    return shot.period_type === 'OVERTIME'
        ? `OT${Math.max(1, shot.period_number - 1)}`
        : `P${shot.period_number}`;
}

const isUnfiltered = computed(
    () => analysisMode.value === 'all' && selectedPeriod.value === 'all',
);

const filteredShots = computed<ShotChartPoint[]>(() => {
    if (isUnfiltered.value) {
        return props.shotChart.shots;
    }

    return props.shotChart.shots.filter((shot) => {
        if (analysisMode.value === 'team_a' && shot.side !== 'A') {
            return false;
        }
        if (analysisMode.value === 'team_b' && shot.side !== 'B') {
            return false;
        }
        if (analysisMode.value === 'player') {
            const key = `${shot.team_name}::${shot.player_name}::${shot.jersey_number ?? ''}`;
            if (selectedPlayerKey.value && key !== selectedPlayerKey.value) {
                return false;
            }
        }
        if (
            selectedPeriod.value !== 'all' &&
            formatShotPeriod(shot) !== selectedPeriod.value
        ) {
            return false;
        }

        return true;
    });
});

const activeZones = computed<ShotZoneStats[]>(() => {
    if (isUnfiltered.value) {
        return props.shotChart.zones;
    }

    const buckets = new Map<string, { fga: number; fgm: number; points: number }>();
    for (const zoneName of ZONE_ORDER) {
        buckets.set(zoneName, { fga: 0, fgm: 0, points: 0 });
    }

    for (const shot of filteredShots.value) {
        const current = buckets.get(shot.zone) ?? { fga: 0, fgm: 0, points: 0 };
        current.fga += 1;
        if (shot.made) {
            current.fgm += 1;
        }
        current.points += shot.points_awarded;
        buckets.set(shot.zone, current);
    }

    return Array.from(buckets.entries()).map(([zone, data]) => ({
        zone,
        fga: data.fga,
        fgm: data.fgm,
        fg_pct:
            data.fga > 0 ? Math.round((data.fgm / data.fga) * 1000) / 10 : 0,
        points: data.points,
        points_per_fga:
            data.fga > 0 ? Math.round((data.points / data.fga) * 100) / 100 : 0,
    }));
});

const activeSummary = computed(() => {
    if (isUnfiltered.value) {
        return props.shotChart.summary;
    }

    const fga = filteredShots.value.length;
    const fgm = filteredShots.value.filter((s) => s.made).length;
    const points = filteredShots.value.reduce(
        (sum, s) => sum + s.points_awarded,
        0,
    );

    return {
        total_located_shots: fga,
        made_located_shots: fgm,
        missed_located_shots: fga - fgm,
        overall_fg_pct: fga > 0 ? Math.round((fgm / fga) * 1000) / 10 : 0,
        total_located_points: points,
    };
});

const activeTargetLabel = computed(() => {
    if (analysisMode.value === 'team_a') {
        return singleSelectedGame.value
            ? `${singleSelectedGame.value.teamAName} (Team A)`
            : 'All Team A Sides';
    }
    if (analysisMode.value === 'team_b') {
        return singleSelectedGame.value
            ? `${singleSelectedGame.value.teamBName} (Team B)`
            : 'All Team B Sides';
    }
    if (analysisMode.value === 'player') {
        const found = playerOptions.value.find(
            (p) => p.key === selectedPlayerKey.value,
        );
        return found ? found.label : 'Individual Player';
    }
    return 'All Players';
});

const competitionLabel = computed(() => {
    if (singleSelectedGame.value) {
        return `${singleSelectedGame.value.competitionName} — ${singleSelectedGame.value.teamAName} vs ${singleSelectedGame.value.teamBName}`;
    }
    if (selectedGames.value.length > 1) {
        return `Multi-Game Aggregation (${selectedGames.value.length} Matches)`;
    }
    return 'No Match Selected';
});

function toggleGameSelection(gameId: number): void {
    const idx = pendingGameIds.value.indexOf(gameId);
    if (idx === -1) {
        pendingGameIds.value.push(gameId);
    } else if (pendingGameIds.value.length > 1) {
        pendingGameIds.value.splice(idx, 1);
    }
}

function selectAllGames(): void {
    pendingGameIds.value = props.games.map((g) => g.id);
}

function applyGameSelection(): void {
    router.get(
        shotZoneReport().url,
        { game_ids: pendingGameIds.value },
        { preserveScroll: true },
    );
}

function setMode(mode: 'all' | 'team_a' | 'team_b' | 'player'): void {
    analysisMode.value = mode;
    if (
        mode === 'player' &&
        !selectedPlayerKey.value &&
        playerOptions.value.length > 0
    ) {
        selectedPlayerKey.value = playerOptions.value[0].key;
    }
}

function printReport(): void {
    window.print();
}
</script>

<template>
    <div
        class="mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 md:p-8 print:max-w-none print:gap-4 print:p-0"
    >
        <Head title="Shot Zone Performance Report" />

        <!-- Top Action Bar (hidden on print) -->
        <div
            class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border bg-card p-4 print:hidden"
        >
            <div class="flex flex-wrap items-center gap-2">
                <Button variant="outline" size="sm" as-child>
                    <Link :href="gamesIndex()">
                        <ArrowLeft class="size-4" />
                        Back to Games
                    </Link>
                </Button>
                <Button
                    v-if="singleSelectedGame"
                    variant="outline"
                    size="sm"
                    as-child
                >
                    <Link :href="gameReport({ game: singleSelectedGame.id })">
                        <FileText class="size-4" />
                        Official Match Report
                    </Link>
                </Button>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <Button variant="default" size="sm" @click="printReport">
                    <Printer class="size-4" />
                    Print Shot Zone Report
                </Button>
                <template v-if="singleSelectedGame">
                    <Button variant="outline" size="sm" as-child>
                        <a
                            :href="
                                exportReportCsv.url(
                                    { game: singleSelectedGame.id },
                                    { query: { type: 'zone-statistics' } },
                                )
                            "
                        >
                            <Download class="size-4" />
                            Zone Stats CSV
                        </a>
                    </Button>
                    <Button variant="outline" size="sm" as-child>
                        <a
                            :href="
                                exportReportCsv.url(
                                    { game: singleSelectedGame.id },
                                    { query: { type: 'shot-data' } },
                                )
                            "
                        >
                            <Download class="size-4" />
                            Shot Data CSV
                        </a>
                    </Button>
                </template>
            </div>
        </div>

        <!-- Report Header -->
        <header
            class="rounded-2xl border border-border bg-card p-6 shadow-xs print:rounded-none print:border-x-0 print:border-t-0 print:border-b-2 print:border-slate-900 print:px-0 print:py-3 print:shadow-none"
        >
            <div
                class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between"
            >
                <div class="flex items-center gap-3">
                    <div
                        class="flex size-11 items-center justify-center rounded-xl bg-primary text-primary-foreground print:border print:border-slate-900 print:bg-slate-900"
                    >
                        <AppLogoIcon class="size-6 fill-current" />
                    </div>
                    <div>
                        <p
                            class="text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                        >
                            HoopLytic 3x3 Analytics
                        </p>
                        <h1
                            class="text-2xl font-extrabold tracking-tight text-foreground"
                        >
                            Shot Zone Performance Report
                        </h1>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <Badge variant="secondary" class="font-semibold">
                        <Target class="mr-1 size-3.5" />
                        {{ shotChart.games_count ?? selectedGames.length }}
                        {{
                            (shotChart.games_count ?? selectedGames.length) === 1
                                ? 'Game'
                                : 'Games'
                        }}
                    </Badge>
                    <Badge variant="outline">
                        Period:
                        {{
                            selectedPeriod === 'all'
                                ? 'All Periods'
                                : selectedPeriod
                        }}
                    </Badge>
                </div>
            </div>

            <div
                class="mt-4 grid grid-cols-1 gap-3 border-t border-border pt-4 text-sm sm:grid-cols-3"
            >
                <div>
                    <span class="text-xs text-muted-foreground uppercase"
                        >Competition / Match</span
                    >
                    <p class="font-semibold text-foreground">
                        {{ competitionLabel }}
                    </p>
                </div>
                <div>
                    <span class="text-xs text-muted-foreground uppercase"
                        >Analyzed Scope</span
                    >
                    <p class="font-semibold text-foreground">
                        {{ activeTargetLabel }}
                    </p>
                </div>
                <div>
                    <span class="text-xs text-muted-foreground uppercase"
                        >Games Included</span
                    >
                    <p class="font-semibold text-foreground">
                        {{ shotChart.games_count ?? selectedGames.length }}
                        match(es)
                    </p>
                </div>
            </div>
        </header>

        <!-- Interactive Filters (hidden on print) -->
        <section
            class="grid grid-cols-1 gap-4 rounded-xl border border-border bg-card p-5 lg:grid-cols-12 print:hidden"
        >
            <!-- Multi-game selector -->
            <div class="flex flex-col gap-3 lg:col-span-5">
                <div class="flex items-center justify-between">
                    <span
                        class="flex items-center gap-1.5 text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                    >
                        <Filter class="size-3.5" />
                        Select Games to Aggregate
                    </span>
                    <button
                        type="button"
                        class="text-xs font-medium text-primary hover:underline"
                        @click="selectAllGames"
                    >
                        Select All ({{ games.length }})
                    </button>
                </div>

                <div
                    class="max-h-44 space-y-1.5 overflow-y-auto rounded-lg border border-border bg-muted/30 p-2"
                >
                    <label
                        v-for="g in games"
                        :key="g.id"
                        class="flex cursor-pointer items-center justify-between gap-2 rounded-md px-2.5 py-1.5 text-xs hover:bg-muted"
                    >
                        <span class="flex items-center gap-2">
                            <input
                                type="checkbox"
                                :checked="pendingGameIds.includes(g.id)"
                                class="size-3.5 rounded border-border text-primary"
                                @change="toggleGameSelection(g.id)"
                            />
                            <span class="font-medium text-foreground">
                                {{ g.teamAName }} vs {{ g.teamBName }}
                            </span>
                        </span>
                        <span class="tabular-nums text-muted-foreground">
                            {{ g.scoreA }}-{{ g.scoreB }}
                        </span>
                    </label>
                    <p
                        v-if="games.length === 0"
                        class="py-3 text-center text-xs text-muted-foreground"
                    >
                        No games found in this workspace.
                    </p>
                </div>

                <Button
                    size="sm"
                    variant="secondary"
                    :disabled="pendingGameIds.length === 0"
                    @click="applyGameSelection"
                >
                    Apply Game Selection ({{ pendingGameIds.length }})
                </Button>
            </div>

            <!-- Mode & Period Filters -->
            <div class="flex flex-col justify-between gap-4 lg:col-span-7">
                <div class="space-y-2">
                    <span
                        class="text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                    >
                        Analysis Mode
                    </span>
                    <div class="flex flex-wrap gap-2">
                        <Button
                            size="sm"
                            :variant="
                                analysisMode === 'all' ? 'default' : 'outline'
                            "
                            @click="setMode('all')"
                        >
                            All Players
                        </Button>
                        <Button
                            size="sm"
                            :variant="
                                analysisMode === 'team_a'
                                    ? 'default'
                                    : 'outline'
                            "
                            @click="setMode('team_a')"
                        >
                            Team A
                        </Button>
                        <Button
                            size="sm"
                            :variant="
                                analysisMode === 'team_b'
                                    ? 'default'
                                    : 'outline'
                            "
                            @click="setMode('team_b')"
                        >
                            Team B
                        </Button>
                        <Button
                            size="sm"
                            :variant="
                                analysisMode === 'player'
                                    ? 'default'
                                    : 'outline'
                            "
                            :disabled="playerOptions.length === 0"
                            @click="setMode('player')"
                        >
                            Individual Player
                        </Button>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div v-if="analysisMode === 'player'">
                        <label
                            for="shot-zone-player"
                            class="mb-1 block text-xs font-medium text-muted-foreground"
                        >
                            Select Player
                        </label>
                        <select
                            id="shot-zone-player"
                            v-model="selectedPlayerKey"
                            class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                        >
                            <option
                                v-for="player in playerOptions"
                                :key="player.key"
                                :value="player.key"
                            >
                                {{ player.label }}
                            </option>
                        </select>
                    </div>

                    <div>
                        <label
                            for="shot-zone-period"
                            class="mb-1 block text-xs font-medium text-muted-foreground"
                        >
                            Period Filter
                        </label>
                        <select
                            id="shot-zone-period"
                            v-model="selectedPeriod"
                            class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                        >
                            <option value="all">All Periods</option>
                            <option
                                v-for="period in periodOptions"
                                :key="period"
                                :value="period"
                            >
                                {{ period }}
                            </option>
                        </select>
                    </div>

                    <label
                        class="flex cursor-pointer items-center gap-2 self-end pb-1.5 text-sm text-foreground"
                    >
                        <input
                            v-model="showShotMarkers"
                            type="checkbox"
                            class="size-4 rounded border-border text-primary"
                        />
                        Show Individual Shot Markers
                    </label>
                </div>
            </div>
        </section>

        <!-- Summary KPI Cards -->
        <section class="grid grid-cols-2 gap-4 sm:grid-cols-4">
            <div
                class="rounded-xl border border-border bg-card p-4 print:border-slate-300"
            >
                <p class="text-xs font-medium text-muted-foreground uppercase">
                    Field Goals Made
                </p>
                <p
                    class="mt-1 text-2xl font-extrabold tabular-nums text-foreground"
                >
                    {{ activeSummary.made_located_shots }}
                </p>
            </div>
            <div
                class="rounded-xl border border-border bg-card p-4 print:border-slate-300"
            >
                <p class="text-xs font-medium text-muted-foreground uppercase">
                    Field Goals Attempted
                </p>
                <p
                    class="mt-1 text-2xl font-extrabold tabular-nums text-foreground"
                >
                    {{ activeSummary.total_located_shots }}
                </p>
            </div>
            <div
                class="rounded-xl border border-border bg-card p-4 print:border-slate-300"
            >
                <p class="text-xs font-medium text-muted-foreground uppercase">
                    Overall FG%
                </p>
                <p
                    class="mt-1 text-2xl font-extrabold tabular-nums text-primary"
                >
                    {{ activeSummary.overall_fg_pct.toFixed(1) }}%
                </p>
            </div>
            <div
                class="rounded-xl border border-border bg-card p-4 print:border-slate-300"
            >
                <p class="text-xs font-medium text-muted-foreground uppercase">
                    Total Shot Points
                </p>
                <p
                    class="mt-1 text-2xl font-extrabold tabular-nums text-foreground"
                >
                    {{ activeSummary.total_located_points }}
                </p>
            </div>
        </section>

        <!-- Court Visualization + 7-Zone Table -->
        <section
            class="grid grid-cols-1 gap-6 lg:grid-cols-12 print:grid-cols-12"
        >
            <div
                class="rounded-2xl border border-border bg-card p-5 lg:col-span-6 print:col-span-6 print:border-slate-300"
            >
                <div class="mb-3 flex items-center justify-between">
                    <h2 class="text-base font-bold text-foreground">
                        7-Zone Half-Court Heat Map
                    </h2>
                    <span class="text-xs text-muted-foreground">
                        {{ filteredShots.length }} plotted shots
                    </span>
                </div>
                <ShotZoneCourt
                    :zones="activeZones"
                    :shots="filteredShots"
                    :show-shot-markers="showShotMarkers"
                />
            </div>

            <div
                class="rounded-2xl border border-border bg-card p-5 lg:col-span-6 print:col-span-6 print:border-slate-300"
            >
                <h2 class="mb-3 text-base font-bold text-foreground">
                    Zone Efficiency Breakdown
                </h2>
                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-sm">
                        <thead>
                            <tr
                                class="border-b border-border text-left text-xs font-semibold text-muted-foreground uppercase"
                            >
                                <th class="py-2 pr-3">Zone</th>
                                <th class="px-2 py-2 text-right">FGM / FGA</th>
                                <th class="px-2 py-2 text-right">FG%</th>
                                <th class="px-2 py-2 text-right">PTS</th>
                                <th class="py-2 pl-2 text-right">PTS / FGA</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border/70">
                            <tr
                                v-for="zone in activeZones"
                                :key="zone.zone"
                                class="hover:bg-muted/40"
                            >
                                <td class="py-2.5 pr-3 font-medium text-foreground">
                                    {{ zone.zone }}
                                </td>
                                <td
                                    class="px-2 py-2.5 text-right tabular-nums text-foreground"
                                >
                                    {{ zone.fgm }}/{{ zone.fga }}
                                </td>
                                <td
                                    class="px-2 py-2.5 text-right font-semibold tabular-nums"
                                >
                                    {{ zone.fg_pct.toFixed(1) }}%
                                </td>
                                <td
                                    class="px-2 py-2.5 text-right tabular-nums text-foreground"
                                >
                                    {{ zone.points }}
                                </td>
                                <td
                                    class="py-2.5 pl-2 text-right tabular-nums text-muted-foreground"
                                >
                                    {{ zone.points_per_fga.toFixed(2) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </div>
</template>
