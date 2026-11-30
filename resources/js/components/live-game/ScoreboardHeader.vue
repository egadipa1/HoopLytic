<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    BarChart3,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    Clock,
    Pause,
    Play,
    RefreshCw,
    SkipForward,
    Square,
} from '@lucide/vue';
import { computed } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { report as gameReport } from '@/routes/games';
import type {
    LiveGameData,
    LiveGamePeriod,
    LiveGameTeam,
    LiveGameTeamStatistics,
} from '@/types';

const props = defineProps<{
    game: LiveGameData;
    teamA: LiveGameTeam | null;
    teamB: LiveGameTeam | null;
    teamAStats: LiveGameTeamStatistics | null;
    teamBStats: LiveGameTeamStatistics | null;
    activePeriod: LiveGamePeriod | null;
    displayClockSeconds: number;
    processing: boolean;
}>();

const emit = defineEmits<{
    (e: 'start-game'): void;
    (e: 'pause-game'): void;
    (e: 'resume-game'): void;
    (e: 'end-period'): void;
    (e: 'next-period'): void;
    (e: 'finish-game'): void;
    (e: 'set-possession', teamId: number): void;
    (e: 'refresh'): void;
}>();

const formattedClock = computed(() => {
    const total = Math.max(0, props.displayClockSeconds);
    const minutes = Math.floor(total / 60);
    const seconds = total % 60;

    return `${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;
});

const periodLabel = computed(() => {
    if (props.game.isOvertime) {
        return `OT${Math.max(1, props.game.currentPeriodNumber - 1)}`;
    }

    return `Period ${props.game.currentPeriodNumber}`;
});

const statusBadgeClass = computed(() => {
    switch (props.game.status) {
        case 'LIVE':
            return 'bg-emerald-600 text-white hover:bg-emerald-600';
        case 'PAUSED':
            return 'bg-amber-500/15 text-amber-700 border-amber-500/30 dark:text-amber-300';
        case 'READY':
            return 'bg-blue-500/15 text-blue-700 border-blue-500/30 dark:text-blue-300';
        case 'FINISHED':
            return 'bg-muted text-muted-foreground';
        default:
            return '';
    }
});

const isTeamAPossession = computed(
    () =>
        props.teamA !== null &&
        props.game.possessionGameTeamId === props.teamA.id,
);

const isTeamBPossession = computed(
    () =>
        props.teamB !== null &&
        props.game.possessionGameTeamId === props.teamB.id,
);

const canEndPeriod = computed(
    () =>
        (props.game.status === 'LIVE' || props.game.status === 'PAUSED') &&
        props.activePeriod?.status === 'LIVE',
);

const canStartNextPeriod = computed(
    () =>
        (props.game.status === 'LIVE' || props.game.status === 'PAUSED') &&
        props.activePeriod?.status === 'ENDED',
);
</script>

<template>
    <div class="rounded-xl border border-border bg-card shadow-xs">
        <!-- Top Meta & Lifecycle Bar -->
        <div
            class="flex flex-wrap items-center justify-between gap-3 border-b border-border px-4 py-2.5"
        >
            <div class="flex flex-wrap items-center gap-2 text-xs">
                <span class="text-sm font-semibold text-foreground">
                    {{
                        game.competitionName ||
                        (game.gameMode === 'TOURNAMENT'
                            ? 'Tournament Match'
                            : 'Regular 3x3 Match')
                    }}
                </span>
                <span v-if="game.gameNumber" class="text-muted-foreground">
                    • #{{ game.gameNumber }}
                </span>
                <span v-if="game.venue" class="text-muted-foreground">
                    • {{ game.venue
                    }}<template v-if="game.court">
                        ({{ game.court }})</template
                    >
                </span>
                <Badge :class="statusBadgeClass" class="ml-1 text-[11px]">
                    <span
                        v-if="game.status === 'LIVE'"
                        class="mr-1.5 inline-block size-1.5 animate-pulse rounded-full bg-white"
                    />
                    {{ game.status }}
                </Badge>
                <Badge variant="outline" class="text-[11px]">
                    {{ periodLabel }}
                    <span
                        v-if="activePeriod"
                        class="ml-1 text-muted-foreground"
                    >
                        ({{ activePeriod.status }})
                    </span>
                </Badge>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <Button
                    variant="ghost"
                    size="sm"
                    :disabled="processing"
                    title="Refresh game state"
                    @click="emit('refresh')"
                >
                    <RefreshCw class="size-3.5" />
                    <span class="hidden sm:inline">Sync</span>
                </Button>

                <Button
                    v-if="game.status === 'READY'"
                    size="sm"
                    class="bg-emerald-600 text-white hover:bg-emerald-700"
                    :disabled="processing"
                    @click="emit('start-game')"
                >
                    <Play class="size-3.5" />
                    Start Game
                </Button>

                <Button
                    v-if="game.status === 'LIVE'"
                    variant="secondary"
                    size="sm"
                    :disabled="processing"
                    @click="emit('pause-game')"
                >
                    <Pause class="size-3.5" />
                    Pause
                </Button>

                <Button
                    v-if="
                        game.status === 'PAUSED' &&
                        activePeriod?.status === 'LIVE'
                    "
                    size="sm"
                    class="bg-emerald-600 text-white hover:bg-emerald-700"
                    :disabled="processing"
                    @click="emit('resume-game')"
                >
                    <Play class="size-3.5" />
                    Resume
                </Button>

                <Button
                    v-if="canEndPeriod"
                    variant="outline"
                    size="sm"
                    :disabled="processing"
                    @click="emit('end-period')"
                >
                    <Square class="size-3.5" />
                    End Period
                </Button>

                <Button
                    v-if="canStartNextPeriod"
                    variant="outline"
                    size="sm"
                    :disabled="processing"
                    @click="emit('next-period')"
                >
                    <SkipForward class="size-3.5" />
                    Start Next Period
                </Button>

                <Button
                    v-if="game.status === 'LIVE' || game.status === 'PAUSED'"
                    variant="destructive"
                    size="sm"
                    :disabled="processing"
                    @click="emit('finish-game')"
                >
                    <CheckCircle2 class="size-3.5" />
                    Finish Game
                </Button>

                <Button as-child variant="outline" size="sm">
                    <Link :href="gameReport({ game: game.id })">
                        <BarChart3 class="size-3.5" />
                        Report
                    </Link>
                </Button>
            </div>
        </div>

        <!-- Scoreboard + Clock + Possession Row -->
        <div
            class="grid grid-cols-1 items-center gap-4 px-4 py-4 lg:grid-cols-12"
        >
            <!-- Team A -->
            <div class="flex items-center justify-between gap-3 lg:col-span-4">
                <div class="flex min-w-0 items-center gap-3">
                    <span
                        class="h-12 w-2 shrink-0 rounded-full"
                        :style="{
                            backgroundColor: teamA?.primaryColor ?? '#2563eb',
                        }"
                    />
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <span
                                class="truncate text-lg font-bold text-foreground"
                            >
                                {{ teamA?.name ?? 'Team A' }}
                            </span>
                            <Badge
                                v-if="isTeamAPossession"
                                class="bg-amber-500 text-white hover:bg-amber-500"
                            >
                                BALL
                            </Badge>
                        </div>
                        <div
                            class="mt-0.5 flex items-center gap-3 text-xs text-muted-foreground"
                        >
                            <span>
                                Team Fouls:
                                <strong class="text-foreground">{{
                                    teamAStats?.stats.team_fouls ?? 0
                                }}</strong>
                            </span>
                            <span>
                                TO:
                                <strong class="text-foreground">{{
                                    teamAStats?.stats.to ?? 0
                                }}</strong>
                            </span>
                        </div>
                    </div>
                </div>
                <div
                    class="rounded-lg border border-border bg-muted/40 px-4 py-2 text-3xl font-black tabular-nums sm:text-4xl"
                >
                    {{ teamA?.finalScore ?? 0 }}
                </div>
            </div>

            <!-- Game Clock & Possession Toggle -->
            <div
                class="flex flex-col items-center justify-center gap-2 lg:col-span-4"
            >
                <div
                    class="flex items-center gap-2 rounded-xl border border-border bg-background px-5 py-2 shadow-inner"
                >
                    <Clock class="size-4 text-muted-foreground" />
                    <span
                        class="font-mono text-3xl font-extrabold tracking-tight tabular-nums sm:text-4xl"
                        :class="{
                            'text-emerald-600 dark:text-emerald-400':
                                game.clockRunning && game.status === 'LIVE',
                            'text-amber-600 dark:text-amber-400':
                                displayClockSeconds === 0,
                        }"
                    >
                        {{ formattedClock }}
                    </span>
                </div>

                <!-- Manual Possession Controls -->
                <div class="flex items-center gap-1.5">
                    <Button
                        v-if="teamA"
                        size="sm"
                        :variant="isTeamAPossession ? 'default' : 'outline'"
                        class="h-7 gap-1 px-2.5 text-xs"
                        :style="
                            isTeamAPossession
                                ? {
                                      backgroundColor: teamA.primaryColor,
                                      borderColor: teamA.primaryColor,
                                      color: '#ffffff',
                                  }
                                : undefined
                        "
                        :disabled="processing || game.status === 'FINISHED'"
                        @click="emit('set-possession', teamA.id)"
                    >
                        <ChevronLeft class="size-3.5" />
                        {{ teamA.shortName || teamA.name }}
                    </Button>
                    <span
                        class="px-1 text-[10px] font-semibold tracking-wider text-muted-foreground uppercase"
                    >
                        Possession
                    </span>
                    <Button
                        v-if="teamB"
                        size="sm"
                        :variant="isTeamBPossession ? 'default' : 'outline'"
                        class="h-7 gap-1 px-2.5 text-xs"
                        :style="
                            isTeamBPossession
                                ? {
                                      backgroundColor: teamB.primaryColor,
                                      borderColor: teamB.primaryColor,
                                      color: '#ffffff',
                                  }
                                : undefined
                        "
                        :disabled="processing || game.status === 'FINISHED'"
                        @click="emit('set-possession', teamB.id)"
                    >
                        {{ teamB.shortName || teamB.name }}
                        <ChevronRight class="size-3.5" />
                    </Button>
                </div>
            </div>

            <!-- Team B -->
            <div
                class="flex flex-row-reverse items-center justify-between gap-3 lg:col-span-4 lg:flex-row"
            >
                <div
                    class="rounded-lg border border-border bg-muted/40 px-4 py-2 text-3xl font-black tabular-nums sm:text-4xl"
                >
                    {{ teamB?.finalScore ?? 0 }}
                </div>
                <div
                    class="flex min-w-0 items-center justify-end gap-3 text-right"
                >
                    <div class="min-w-0">
                        <div class="flex items-center justify-end gap-2">
                            <Badge
                                v-if="isTeamBPossession"
                                class="bg-amber-500 text-white hover:bg-amber-500"
                            >
                                BALL
                            </Badge>
                            <span
                                class="truncate text-lg font-bold text-foreground"
                            >
                                {{ teamB?.name ?? 'Team B' }}
                            </span>
                        </div>
                        <div
                            class="mt-0.5 flex items-center justify-end gap-3 text-xs text-muted-foreground"
                        >
                            <span>
                                Team Fouls:
                                <strong class="text-foreground">{{
                                    teamBStats?.stats.team_fouls ?? 0
                                }}</strong>
                            </span>
                            <span>
                                TO:
                                <strong class="text-foreground">{{
                                    teamBStats?.stats.to ?? 0
                                }}</strong>
                            </span>
                        </div>
                    </div>
                    <span
                        class="h-12 w-2 shrink-0 rounded-full"
                        :style="{
                            backgroundColor: teamB?.primaryColor ?? '#dc2626',
                        }"
                    />
                </div>
            </div>
        </div>
    </div>
</template>
