<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    BarChart3,
    Calendar,
    Clock,
    Edit2,
    MapPin,
    Play,
    Shield,
    Users,
} from '@lucide/vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import {
    edit as editGame,
    index as gamesIndex,
    live as liveGame,
    report as gameReport,
} from '@/routes/games';
import type { Team } from '@/types';

interface SnapshotPlayer {
    id: number;
    playerId: number | null;
    name: string;
    jerseyNumber: string;
    position: string | null;
    isCaptain: boolean;
    isStarter: boolean;
}

interface SnapshotTeam {
    id: number;
    side: 'A' | 'B';
    teamName: string;
    shortName: string | null;
    primaryColor: string;
    secondaryColor: string | null;
    coachName: string | null;
    finalScore: number;
    players: SnapshotPlayer[];
}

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
            { title: 'Details', href: '#' },
        ],
    }),
});

defineProps<{
    game: {
        id: number;
        gameNumber: string | null;
        competitionName: string | null;
        tournamentName: string | null;
        gameMode: string;
        status: string;
        scheduledAt: string | null;
        venue: string | null;
        city: string | null;
        court: string | null;
        country: string | null;
        periodsCount: number;
        periodDurationSeconds: number;
        targetScore: number;
        overtimeTargetPoints: number;
        canEditSetup: boolean;
        teamA: SnapshotTeam | null;
        teamB: SnapshotTeam | null;
        officials: Array<{
            id: number;
            name: string;
            role: string;
            shirtNumber: string | null;
        }>;
    };
}>();
</script>

<template>
    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <Head
            :title="`${game.teamA?.teamName ?? 'Team A'} vs ${game.teamB?.teamName ?? 'Team B'}`"
        />

        <!-- Header -->
        <div
            class="flex flex-col gap-4 rounded-xl border border-border bg-card p-5 sm:flex-row sm:items-start sm:justify-between"
        >
            <div class="flex flex-col gap-2">
                <div class="flex flex-wrap items-center gap-2">
                    <Badge variant="outline">{{ game.gameMode }}</Badge>
                    <Badge variant="secondary">{{ game.status }}</Badge>
                    <span
                        v-if="game.gameNumber"
                        class="text-xs font-medium text-muted-foreground"
                    >
                        Game #{{ game.gameNumber }}
                    </span>
                </div>
                <h1 class="text-2xl font-bold text-foreground">
                    {{ game.teamA?.teamName ?? 'Team A' }} ({{
                        game.teamA?.finalScore ?? 0
                    }}) vs ({{ game.teamB?.finalScore ?? 0 }})
                    {{ game.teamB?.teamName ?? 'Team B' }}
                </h1>
                <p
                    v-if="game.competitionName"
                    class="text-sm text-muted-foreground"
                >
                    {{ game.competitionName }}
                </p>

                <div
                    class="mt-1 flex flex-wrap items-center gap-x-5 gap-y-1 text-xs text-muted-foreground"
                >
                    <span
                        v-if="game.scheduledAt"
                        class="inline-flex items-center gap-1"
                    >
                        <Calendar class="size-3.5" />
                        {{ new Date(game.scheduledAt).toLocaleString() }}
                    </span>
                    <span
                        v-if="game.venue || game.court"
                        class="inline-flex items-center gap-1"
                    >
                        <MapPin class="size-3.5" />
                        {{
                            [game.venue, game.court, game.city]
                                .filter(Boolean)
                                .join(' • ')
                        }}
                    </span>
                    <span class="inline-flex items-center gap-1">
                        <Clock class="size-3.5" />
                        {{ Math.floor(game.periodDurationSeconds / 60) }} min •
                        Target {{ game.targetScore }} pts (OT
                        {{ game.overtimeTargetPoints }} pts)
                    </span>
                </div>
            </div>

            <div class="flex shrink-0 flex-wrap gap-2">
                <Button v-if="game.canEditSetup" as-child variant="outline">
                    <Link :href="editGame({ game: game.id })">
                        <Edit2 class="size-4" />
                        Edit Setup
                    </Link>
                </Button>
                <Button as-child variant="outline">
                    <Link :href="gameReport({ game: game.id })">
                        <BarChart3 class="size-4" />
                        Statistics Report
                    </Link>
                </Button>
                <Button as-child>
                    <Link :href="liveGame({ game: game.id })">
                        <Play class="size-4" />
                        Open Live Game
                    </Link>
                </Button>
            </div>
        </div>

        <!-- Team Roster Snapshots -->
        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            <div
                v-for="team in [game.teamA, game.teamB].filter(
                    (t): t is SnapshotTeam => t !== null,
                )"
                :key="team.id"
                class="flex flex-col gap-3 rounded-xl border border-border bg-card p-5"
            >
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2.5">
                        <span
                            class="size-3.5 rounded-full"
                            :style="{ backgroundColor: team.primaryColor }"
                        />
                        <h2 class="text-base font-semibold text-foreground">
                            {{ team.teamName }}
                        </h2>
                        <Badge variant="outline" class="text-[11px]">
                            Side {{ team.side }}
                        </Badge>
                    </div>
                    <span class="font-mono text-2xl font-bold">
                        {{ team.finalScore }}
                    </span>
                </div>

                <p
                    v-if="team.coachName"
                    class="text-xs text-muted-foreground"
                >
                    Coach: {{ team.coachName }}
                </p>

                <div class="border-t border-border pt-3">
                    <p
                        class="mb-2 flex items-center gap-1.5 text-xs font-semibold text-muted-foreground uppercase"
                    >
                        <Users class="size-3.5" />
                        Roster Snapshot ({{ team.players.length }})
                    </p>
                    <div
                        v-if="team.players.length === 0"
                        class="text-xs text-muted-foreground"
                    >
                        No players assigned.
                    </div>
                    <div v-else class="flex flex-col gap-1.5">
                        <div
                            v-for="player in team.players"
                            :key="player.id"
                            class="flex items-center justify-between rounded-md border border-border bg-background px-3 py-1.5 text-sm"
                        >
                            <div class="flex items-center gap-2">
                                <span class="font-mono font-bold">
                                    #{{ player.jerseyNumber }}
                                </span>
                                <span>{{ player.name }}</span>
                            </div>
                            <div class="flex items-center gap-1">
                                <Badge
                                    v-if="player.isStarter"
                                    variant="secondary"
                                    class="text-[10px]"
                                >
                                    Starter
                                </Badge>
                                <Badge
                                    v-if="player.isCaptain"
                                    variant="outline"
                                    class="text-[10px]"
                                >
                                    C
                                </Badge>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Officials -->
        <div class="rounded-xl border border-border bg-card p-5">
            <h2
                class="mb-3 flex items-center gap-2 text-base font-semibold text-foreground"
            >
                <Shield class="size-4 text-muted-foreground" />
                Game Officials ({{ game.officials.length }})
            </h2>
            <div
                v-if="game.officials.length === 0"
                class="text-sm text-muted-foreground"
            >
                No officials assigned.
            </div>
            <div v-else class="flex flex-wrap gap-2">
                <Badge
                    v-for="official in game.officials"
                    :key="official.id"
                    variant="secondary"
                    class="px-3 py-1 text-xs"
                >
                    {{ official.role }}: {{ official.name }}
                </Badge>
            </div>
        </div>
    </div>
</template>
