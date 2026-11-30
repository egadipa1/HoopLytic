<script setup lang="ts">
import { BarChart3, Loader2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Badge } from '@/components/ui/badge';
import type {
    LiveGameStatistics,
    LiveGameTeam,
    ShotChartAnalytics,
} from '@/types';

const props = defineProps<{
    statistics: LiveGameStatistics;
    shotChart?: ShotChartAnalytics | null;
    teamA: LiveGameTeam | null;
    teamB: LiveGameTeam | null;
    updating?: boolean;
}>();

const activeTab = ref<'boxscore' | 'zones'>('boxscore');

const teamAStats = computed(() => props.statistics.teams?.A ?? null);
const teamBStats = computed(() => props.statistics.teams?.B ?? null);
const playersA = computed(() => props.statistics.players?.A ?? []);
const playersB = computed(() => props.statistics.players?.B ?? []);

function formatPct(value: number): string {
    return `${Number(value ?? 0).toFixed(1)}%`;
}
</script>

<template>
    <div
        class="flex max-h-[34rem] flex-col gap-4 overflow-y-auto rounded-xl border border-border bg-card p-3 pr-2"
    >
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2">
                <BarChart3 class="size-4 text-muted-foreground" />
                <h2
                    class="text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                >
                    Live Statistics (Box Score)
                </h2>
                <Badge
                    v-if="updating"
                    variant="secondary"
                    class="gap-1 text-[10px]"
                >
                    <Loader2 class="size-2.5 animate-spin" />
                    Updating
                </Badge>
            </div>

            <div v-if="shotChart" class="flex items-center gap-1">
                <button
                    type="button"
                    class="rounded-md px-2 py-1 text-xs font-medium transition-colors"
                    :class="
                        activeTab === 'boxscore'
                            ? 'bg-primary text-primary-foreground'
                            : 'text-muted-foreground hover:bg-muted'
                    "
                    @click="activeTab = 'boxscore'"
                >
                    Box Score
                </button>
                <button
                    type="button"
                    class="rounded-md px-2 py-1 text-xs font-medium transition-colors"
                    :class="
                        activeTab === 'zones'
                            ? 'bg-primary text-primary-foreground'
                            : 'text-muted-foreground hover:bg-muted'
                    "
                    @click="activeTab = 'zones'"
                >
                    Shot Zones ({{ shotChart.summary.total_located_shots }})
                </button>
            </div>
        </div>

        <template v-if="activeTab === 'boxscore'">
            <!-- Team Comparison Summary -->
            <div
                v-if="teamAStats && teamBStats"
                class="overflow-x-auto rounded-lg border border-border"
            >
                <table class="w-full text-left text-xs">
                    <thead
                        class="bg-muted/50 text-[11px] text-muted-foreground"
                    >
                        <tr>
                            <th class="px-3 py-2 font-semibold">Team</th>
                            <th class="px-2 py-2 text-right font-semibold">
                                PTS
                            </th>
                            <th class="px-2 py-2 text-right font-semibold">
                                FG
                            </th>
                            <th class="px-2 py-2 text-right font-semibold">
                                FG%
                            </th>
                            <th class="px-2 py-2 text-right font-semibold">
                                1PT
                            </th>
                            <th class="px-2 py-2 text-right font-semibold">
                                1P%
                            </th>
                            <th class="px-2 py-2 text-right font-semibold">
                                2PT
                            </th>
                            <th class="px-2 py-2 text-right font-semibold">
                                2P%
                            </th>
                            <th class="px-2 py-2 text-right font-semibold">
                                FT
                            </th>
                            <th class="px-2 py-2 text-right font-semibold">
                                FT%
                            </th>
                            <th class="px-2 py-2 text-right font-semibold">
                                OREB
                            </th>
                            <th class="px-2 py-2 text-right font-semibold">
                                DREB
                            </th>
                            <th class="px-2 py-2 text-right font-semibold">
                                REB
                            </th>
                            <th class="px-2 py-2 text-right font-semibold">
                                AST
                            </th>
                            <th class="px-2 py-2 text-right font-semibold">
                                STL
                            </th>
                            <th class="px-2 py-2 text-right font-semibold">
                                TO
                            </th>
                            <th class="px-2 py-2 text-right font-semibold">
                                PF
                            </th>
                            <th class="px-2 py-2 text-right font-semibold">
                                TF
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border tabular-nums">
                        <tr
                            v-for="(tStat, idx) in [teamAStats, teamBStats]"
                            :key="tStat.game_team_id"
                        >
                            <td
                                class="px-3 py-2 font-semibold whitespace-nowrap text-foreground"
                            >
                                <span
                                    class="mr-2 inline-block size-2 rounded-full"
                                    :style="{
                                        backgroundColor:
                                            idx === 0
                                                ? teamA?.primaryColor
                                                : teamB?.primaryColor,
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

            <!-- 18-Column Player Box Scores -->
            <div class="flex flex-col gap-3">
                <div
                    v-for="(group, sideIdx) in [
                        {
                            team: teamA,
                            teamStats: teamAStats,
                            players: playersA,
                        },
                        {
                            team: teamB,
                            teamStats: teamBStats,
                            players: playersB,
                        },
                    ]"
                    :key="sideIdx"
                    class="overflow-x-auto rounded-lg border border-border"
                >
                    <div
                        class="flex items-center gap-2 border-b border-border bg-muted/40 px-3 py-1.5 text-xs font-bold"
                    >
                        <span
                            class="size-2 rounded-full"
                            :style="{
                                backgroundColor:
                                    group.team?.primaryColor ?? '#64748b',
                            }"
                        />
                        {{
                            group.team?.name ??
                            `Team ${sideIdx === 0 ? 'A' : 'B'}`
                        }}
                    </div>
                    <table class="w-full text-left text-xs">
                        <thead
                            class="bg-muted/20 text-[11px] text-muted-foreground"
                        >
                            <tr>
                                <th class="px-2.5 py-1.5 font-semibold">
                                    Player
                                </th>
                                <th
                                    class="px-1.5 py-1.5 text-right font-semibold"
                                >
                                    PTS
                                </th>
                                <th
                                    class="px-1.5 py-1.5 text-right font-semibold"
                                >
                                    FGM/A
                                </th>
                                <th
                                    class="px-1.5 py-1.5 text-right font-semibold"
                                >
                                    FG%
                                </th>
                                <th
                                    class="px-1.5 py-1.5 text-right font-semibold"
                                >
                                    1PM/A
                                </th>
                                <th
                                    class="px-1.5 py-1.5 text-right font-semibold"
                                >
                                    1P%
                                </th>
                                <th
                                    class="px-1.5 py-1.5 text-right font-semibold"
                                >
                                    2PM/A
                                </th>
                                <th
                                    class="px-1.5 py-1.5 text-right font-semibold"
                                >
                                    2P%
                                </th>
                                <th
                                    class="px-1.5 py-1.5 text-right font-semibold"
                                >
                                    FTM/A
                                </th>
                                <th
                                    class="px-1.5 py-1.5 text-right font-semibold"
                                >
                                    FT%
                                </th>
                                <th
                                    class="px-1.5 py-1.5 text-right font-semibold"
                                >
                                    OREB
                                </th>
                                <th
                                    class="px-1.5 py-1.5 text-right font-semibold"
                                >
                                    DREB
                                </th>
                                <th
                                    class="px-1.5 py-1.5 text-right font-semibold"
                                >
                                    REB
                                </th>
                                <th
                                    class="px-1.5 py-1.5 text-right font-semibold"
                                >
                                    AST
                                </th>
                                <th
                                    class="px-1.5 py-1.5 text-right font-semibold"
                                >
                                    STL
                                </th>
                                <th
                                    class="px-1.5 py-1.5 text-right font-semibold"
                                >
                                    TO
                                </th>
                                <th
                                    class="px-1.5 py-1.5 text-right font-semibold"
                                >
                                    PF
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border tabular-nums">
                            <tr
                                v-for="p in group.players"
                                :key="p.game_player_id"
                            >
                                <td
                                    class="px-2.5 py-1.5 font-medium whitespace-nowrap"
                                >
                                    #{{ p.jersey_number ?? '•' }}
                                    {{ p.player_name }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right font-bold">
                                    {{ p.stats.pts }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{ p.stats.fgm }}/{{ p.stats.fga }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{ formatPct(p.stats.fg_pct) }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{ p.stats.one_pm }}/{{ p.stats.one_pa }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{ formatPct(p.stats.one_p_pct) }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{ p.stats.two_pm }}/{{ p.stats.two_pa }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{ formatPct(p.stats.two_p_pct) }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{ p.stats.ftm }}/{{ p.stats.fta }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{ formatPct(p.stats.ft_pct) }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{ p.stats.oreb }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{ p.stats.dreb }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{ p.stats.reb }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{ p.stats.ast }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{ p.stats.stl }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{ p.stats.to }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{ p.stats.pf }}
                                </td>
                            </tr>
                            <tr
                                v-if="group.teamStats"
                                class="bg-muted/30 font-semibold"
                            >
                                <td class="px-2.5 py-1.5">Team Totals</td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{ group.teamStats.stats.pts }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{ group.teamStats.stats.fgm }}/{{
                                        group.teamStats.stats.fga
                                    }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{
                                        formatPct(group.teamStats.stats.fg_pct)
                                    }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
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
                                <td class="px-1.5 py-1.5 text-right">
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
                                <td class="px-1.5 py-1.5 text-right">
                                    {{ group.teamStats.stats.ftm }}/{{
                                        group.teamStats.stats.fta
                                    }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{
                                        formatPct(group.teamStats.stats.ft_pct)
                                    }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{ group.teamStats.stats.oreb }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{ group.teamStats.stats.dreb }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{ group.teamStats.stats.reb }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{ group.teamStats.stats.ast }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{ group.teamStats.stats.stl }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{ group.teamStats.stats.to }}
                                </td>
                                <td class="px-1.5 py-1.5 text-right">
                                    {{ group.teamStats.stats.pf }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </template>

        <!-- 7-Zone Shot Chart Breakdown Tab -->
        <template v-else-if="shotChart">
            <div
                v-if="shotChart.summary.total_located_shots === 0"
                class="rounded-lg border border-dashed border-border py-8 text-center text-xs text-muted-foreground"
            >
                No located shots recorded yet.
                <span v-if="shotChart.summary.unlocated_shots_count > 0">
                    ({{ shotChart.summary.unlocated_shots_count }} shots
                    without coordinates)
                </span>
            </div>

            <div v-else class="flex flex-col gap-3">
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                    <div class="rounded-lg border border-border p-2 text-xs">
                        <p class="text-[11px] text-muted-foreground">
                            Located FG
                        </p>
                        <p class="font-bold">
                            {{ shotChart.summary.made_located_shots }}/{{
                                shotChart.summary.total_located_shots
                            }}
                            ({{ formatPct(shotChart.summary.overall_fg_pct) }})
                        </p>
                    </div>
                    <div class="rounded-lg border border-border p-2 text-xs">
                        <p class="text-[11px] text-muted-foreground">
                            Located Points
                        </p>
                        <p class="font-bold">
                            {{ shotChart.summary.total_located_points }} PTS
                        </p>
                    </div>
                    <div class="rounded-lg border border-border p-2 text-xs">
                        <p class="text-[11px] text-muted-foreground">
                            Most Attempted
                        </p>
                        <p class="truncate font-bold">
                            {{ shotChart.summary.most_attempted_zone ?? '—' }}
                        </p>
                    </div>
                    <div class="rounded-lg border border-border p-2 text-xs">
                        <p class="text-[11px] text-muted-foreground">
                            Highest FG%
                        </p>
                        <p class="truncate font-bold">
                            {{ shotChart.summary.highest_fg_pct_zone ?? '—' }}
                        </p>
                    </div>
                </div>

                <div class="overflow-x-auto rounded-lg border border-border">
                    <table class="w-full text-left text-xs">
                        <thead
                            class="bg-muted/40 text-[11px] text-muted-foreground"
                        >
                            <tr>
                                <th class="px-3 py-1.5 font-semibold">Zone</th>
                                <th
                                    class="px-2 py-1.5 text-right font-semibold"
                                >
                                    FGA
                                </th>
                                <th
                                    class="px-2 py-1.5 text-right font-semibold"
                                >
                                    FGM
                                </th>
                                <th
                                    class="px-2 py-1.5 text-right font-semibold"
                                >
                                    FG%
                                </th>
                                <th
                                    class="px-2 py-1.5 text-right font-semibold"
                                >
                                    PTS
                                </th>
                                <th
                                    class="px-2 py-1.5 text-right font-semibold"
                                >
                                    PTS/FGA
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border tabular-nums">
                            <tr v-for="z in shotChart.zones" :key="z.zone">
                                <td class="px-3 py-1.5 font-medium">
                                    {{ z.zone }}
                                </td>
                                <td class="px-2 py-1.5 text-right">
                                    {{ z.fga }}
                                </td>
                                <td class="px-2 py-1.5 text-right">
                                    {{ z.fgm }}
                                </td>
                                <td class="px-2 py-1.5 text-right">
                                    {{ formatPct(z.fg_pct) }}
                                </td>
                                <td class="px-2 py-1.5 text-right">
                                    {{ z.points }}
                                </td>
                                <td class="px-2 py-1.5 text-right">
                                    {{ z.points_per_fga.toFixed(2) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </template>
    </div>
</template>
