<script setup lang="ts">
import { BarChart3 } from '@lucide/vue';
import { computed } from 'vue';
import type { LiveGameStatistics, LiveGameTeam } from '@/types';

const props = defineProps<{
    statistics: LiveGameStatistics;
    teamA: LiveGameTeam | null;
    teamB: LiveGameTeam | null;
}>();

const teamAStats = computed(() => props.statistics.teams?.A ?? null);
const teamBStats = computed(() => props.statistics.teams?.B ?? null);
const playersA = computed(() => props.statistics.players?.A ?? []);
const playersB = computed(() => props.statistics.players?.B ?? []);
</script>

<template>
    <div class="flex max-h-[32rem] flex-col gap-4 overflow-y-auto rounded-xl border border-border bg-card p-3 pr-2">
        <div class="flex items-center gap-2">
            <BarChart3 class="size-4 text-muted-foreground" />
            <h2
                class="text-xs font-semibold tracking-wider text-muted-foreground uppercase"
            >
                Live Statistics (Box Score)
            </h2>
        </div>

        <!-- Team Comparison Summary -->
        <div
            v-if="teamAStats && teamBStats"
            class="overflow-x-auto rounded-lg border border-border"
        >
            <table class="w-full text-left text-xs">
                <thead class="bg-muted/50 text-[11px] text-muted-foreground">
                    <tr>
                        <th class="px-3 py-2 font-semibold">Team</th>
                        <th class="px-2 py-2 text-right font-semibold">PTS</th>
                        <th class="px-2 py-2 text-right font-semibold">FG</th>
                        <th class="px-2 py-2 text-right font-semibold">1PT</th>
                        <th class="px-2 py-2 text-right font-semibold">2PT</th>
                        <th class="px-2 py-2 text-right font-semibold">FT</th>
                        <th class="px-2 py-2 text-right font-semibold">REB</th>
                        <th class="px-2 py-2 text-right font-semibold">AST</th>
                        <th class="px-2 py-2 text-right font-semibold">STL</th>
                        <th class="px-2 py-2 text-right font-semibold">TO</th>
                        <th class="px-2 py-2 text-right font-semibold">TF</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border tabular-nums">
                    <tr
                        v-for="(tStat, idx) in [teamAStats, teamBStats]"
                        :key="tStat.game_team_id"
                    >
                        <td class="px-3 py-2 font-semibold text-foreground">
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
                            {{ tStat.stats.one_pm }}/{{ tStat.stats.one_pa }}
                        </td>
                        <td class="px-2 py-2 text-right">
                            {{ tStat.stats.two_pm }}/{{ tStat.stats.two_pa }}
                        </td>
                        <td class="px-2 py-2 text-right">
                            {{ tStat.stats.ftm }}/{{ tStat.stats.fta }}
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
                            {{ tStat.stats.team_fouls ?? 0 }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Player Box Scores -->
        <div class="grid grid-cols-1 gap-4 xl:grid-cols-2">
            <div
                v-for="(group, sideIdx) in [
                    { team: teamA, players: playersA },
                    { team: teamB, players: playersB },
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
                    {{ group.team?.name ?? `Team ${sideIdx === 0 ? 'A' : 'B'}` }}
                </div>
                <table class="w-full text-left text-xs">
                    <thead class="bg-muted/20 text-[11px] text-muted-foreground">
                        <tr>
                            <th class="px-2.5 py-1.5 font-semibold">Player</th>
                            <th class="px-1.5 py-1.5 text-right font-semibold">
                                PTS
                            </th>
                            <th class="px-1.5 py-1.5 text-right font-semibold">
                                FG
                            </th>
                            <th class="px-1.5 py-1.5 text-right font-semibold">
                                REB
                            </th>
                            <th class="px-1.5 py-1.5 text-right font-semibold">
                                AST
                            </th>
                            <th class="px-1.5 py-1.5 text-right font-semibold">
                                STL
                            </th>
                            <th class="px-1.5 py-1.5 text-right font-semibold">
                                TO
                            </th>
                            <th class="px-1.5 py-1.5 text-right font-semibold">
                                PF
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border tabular-nums">
                        <tr
                            v-for="p in group.players"
                            :key="p.game_player_id"
                        >
                            <td class="px-2.5 py-1.5 font-medium">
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
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
