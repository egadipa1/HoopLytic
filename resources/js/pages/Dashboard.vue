<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    Activity,
    ArrowRight,
    BadgeCheck,
    Calendar,
    Plus,
    Radio,
    Shield,
    Trophy,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import GameMatchCard from '@/components/dashboard/GameMatchCard.vue';
import PendingInvitationsModal from '@/components/PendingInvitationsModal.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { dashboard } from '@/routes';
import { index as basketballTeamsIndex } from '@/routes/basketball-teams';
import { create as gamesCreate, index as gamesIndex } from '@/routes/games';
import { index as officialsIndex } from '@/routes/officials';
import { index as playersIndex } from '@/routes/players';
import { index as tournamentsIndex } from '@/routes/tournaments';
import type {
    DashboardGameSummary,
    DashboardInvitation,
    DashboardSummary,
    DashboardTournamentSummary,
    Team,
} from '@/types';

const props = withDefaults(
    defineProps<{
        pendingInvitations?: DashboardInvitation[];
        summary: DashboardSummary;
        activeGames?: DashboardGameSummary[];
        recentGames?: DashboardGameSummary[];
        recentTournaments?: DashboardTournamentSummary[];
    }>(),
    {
        pendingInvitations: () => [],
        activeGames: () => [],
        recentGames: () => [],
        recentTournaments: () => [],
    },
);

defineOptions({
    layout: (props: { currentTeam?: Team | null }) => ({
        breadcrumbs: [
            {
                title: 'Dashboard',
                href: props.currentTeam
                    ? dashboard(props.currentTeam.slug).url
                    : '/',
            },
        ],
    }),
});

const page = usePage();
const teamSlug = computed(() => page.props.currentTeam?.slug);

const gamesHref = computed(() =>
    teamSlug.value ? gamesIndex(teamSlug.value).url : '#',
);
const createGameHref = computed(() =>
    teamSlug.value ? gamesCreate(teamSlug.value).url : '#',
);
const teamsHref = computed(() =>
    teamSlug.value ? basketballTeamsIndex(teamSlug.value).url : '#',
);
const playersHref = computed(() =>
    teamSlug.value ? playersIndex(teamSlug.value).url : '#',
);
const tournamentsHref = computed(() =>
    teamSlug.value ? tournamentsIndex(teamSlug.value).url : '#',
);
const officialsHref = computed(() =>
    teamSlug.value ? officialsIndex(teamSlug.value).url : '#',
);

const activeCount = computed(
    () => props.summary.games.live + props.summary.games.paused,
);

function tournamentStatusClass(status: DashboardTournamentSummary['status']) {
    switch (status) {
        case 'ONGOING':
            return 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border-emerald-500/30';
        case 'COMPLETED':
            return 'bg-blue-500/15 text-blue-700 dark:text-blue-300 border-blue-500/30';
        default:
            return '';
    }
}
</script>

<template>
    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <Head title="Dashboard" />

        <PendingInvitationsModal
            v-if="pendingInvitations && pendingInvitations.length > 0"
            :invitations="pendingInvitations"
        />

        <!-- Page Header & Quick Actions -->
        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <div class="flex flex-col gap-1">
                <h2
                    class="text-2xl font-bold tracking-tight text-foreground"
                >
                    Dashboard
                </h2>
                <p class="text-sm text-muted-foreground">
                    FIBA 3x3 match operations, team rosters, and tournament
                    overview.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <Button as-child>
                    <Link :href="createGameHref">
                        <Plus class="size-4" />
                        Create Game
                    </Link>
                </Button>
                <Button variant="outline" as-child>
                    <Link :href="tournamentsHref">
                        <Trophy class="size-4" />
                        Create Tournament
                    </Link>
                </Button>
            </div>
        </div>

        <!-- KPI Summary Cards -->
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <Card>
                <CardHeader
                    class="flex flex-row items-center justify-between pb-2"
                >
                    <CardTitle class="text-sm font-medium text-muted-foreground">
                        Total Games
                    </CardTitle>
                    <Activity class="size-4 text-muted-foreground" />
                </CardHeader>
                <CardContent class="flex flex-col gap-1">
                    <div class="text-3xl font-bold tracking-tight tabular-nums">
                        {{ summary.games.total }}
                    </div>
                    <p class="text-xs text-muted-foreground tabular-nums">
                        {{ summary.games.ready }} ready •
                        {{ summary.games.finished }} finished •
                        {{ summary.games.draft }} draft
                    </p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader
                    class="flex flex-row items-center justify-between pb-2"
                >
                    <CardTitle class="text-sm font-medium text-muted-foreground">
                        Active Matches
                    </CardTitle>
                    <Radio class="size-4 text-emerald-500" />
                </CardHeader>
                <CardContent class="flex flex-col gap-1">
                    <div class="text-3xl font-bold tracking-tight tabular-nums">
                        {{ activeCount }}
                    </div>
                    <p class="text-xs text-muted-foreground tabular-nums">
                        {{ summary.games.live }} live •
                        {{ summary.games.paused }} paused
                    </p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader
                    class="flex flex-row items-center justify-between pb-2"
                >
                    <CardTitle class="text-sm font-medium text-muted-foreground">
                        Teams &amp; Players
                    </CardTitle>
                    <Shield class="size-4 text-muted-foreground" />
                </CardHeader>
                <CardContent class="flex flex-col gap-1">
                    <div class="text-3xl font-bold tracking-tight tabular-nums">
                        {{ summary.teamsCount }}
                    </div>
                    <p class="text-xs text-muted-foreground tabular-nums">
                        {{ summary.playersCount }} registered players
                    </p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader
                    class="flex flex-row items-center justify-between pb-2"
                >
                    <CardTitle class="text-sm font-medium text-muted-foreground">
                        Tournaments
                    </CardTitle>
                    <Trophy class="size-4 text-muted-foreground" />
                </CardHeader>
                <CardContent class="flex flex-col gap-1">
                    <div class="text-3xl font-bold tracking-tight tabular-nums">
                        {{ summary.tournaments.total }}
                    </div>
                    <p class="text-xs text-muted-foreground tabular-nums">
                        {{ summary.tournaments.ongoing }} ongoing •
                        {{ summary.officialsCount }} officials
                    </p>
                </CardContent>
            </Card>
        </div>

        <!-- Main Grid: Active/Recent Matches + Tournaments/Quick Links -->
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            <div class="flex flex-col gap-6 lg:col-span-2">
                <!-- Live & Paused Games -->
                <Card>
                    <CardHeader
                        class="flex flex-row items-center justify-between gap-4"
                    >
                        <div class="flex flex-col gap-1">
                            <CardTitle>Ongoing Matches</CardTitle>
                            <CardDescription>
                                Live and paused games currently in progress.
                            </CardDescription>
                        </div>
                        <Button variant="ghost" size="sm" as-child>
                            <Link :href="gamesHref">
                                View all
                                <ArrowRight class="size-4" />
                            </Link>
                        </Button>
                    </CardHeader>
                    <CardContent>
                        <div
                            v-if="activeGames.length > 0"
                            class="grid grid-cols-1 gap-3 md:grid-cols-2"
                        >
                            <GameMatchCard
                                v-for="game in activeGames"
                                :key="game.id"
                                :game="game"
                            />
                        </div>
                        <div
                            v-else
                            class="flex flex-col items-center justify-center gap-3 rounded-xl border border-dashed border-border px-6 py-8 text-center"
                        >
                            <Radio class="size-8 text-muted-foreground/60" />
                            <div class="flex flex-col gap-1">
                                <p class="text-sm font-medium text-foreground">
                                    No matches in progress
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    Start a scheduled game or configure a new
                                    3x3 match.
                                </p>
                            </div>
                            <Button size="sm" variant="outline" as-child>
                                <Link :href="gamesHref">Go to Games</Link>
                            </Button>
                        </div>
                    </CardContent>
                </Card>

                <!-- Recent Games -->
                <Card>
                    <CardHeader
                        class="flex flex-row items-center justify-between gap-4"
                    >
                        <div class="flex flex-col gap-1">
                            <CardTitle>Recent Matches</CardTitle>
                            <CardDescription>
                                Latest matches across regular and tournament
                                play.
                            </CardDescription>
                        </div>
                        <Button variant="ghost" size="sm" as-child>
                            <Link :href="gamesHref">
                                All games
                                <ArrowRight class="size-4" />
                            </Link>
                        </Button>
                    </CardHeader>
                    <CardContent>
                        <div
                            v-if="recentGames.length > 0"
                            class="grid grid-cols-1 gap-3 md:grid-cols-2"
                        >
                            <GameMatchCard
                                v-for="game in recentGames"
                                :key="game.id"
                                :game="game"
                            />
                        </div>
                        <div
                            v-else
                            class="flex flex-col items-center justify-center gap-3 rounded-xl border border-dashed border-border px-6 py-10 text-center"
                        >
                            <Activity class="size-8 text-muted-foreground/60" />
                            <div class="flex flex-col gap-1">
                                <p class="text-sm font-medium text-foreground">
                                    No matches recorded yet
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    Create your first 3x3 game to track plays,
                                    possession, and box scores.
                                </p>
                            </div>
                            <Button size="sm" as-child>
                                <Link :href="gamesHref">
                                    <Plus class="size-4" />
                                    Create Game
                                </Link>
                            </Button>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <!-- Right Column: Tournaments & Directory -->
            <div class="flex flex-col gap-6">
                <Card>
                    <CardHeader
                        class="flex flex-row items-center justify-between gap-4"
                    >
                        <div class="flex flex-col gap-1">
                            <CardTitle>Tournaments</CardTitle>
                            <CardDescription class="tabular-nums">
                                {{ summary.tournaments.ongoing }} ongoing •
                                {{ summary.tournaments.completed }} completed
                            </CardDescription>
                        </div>
                        <Button variant="ghost" size="sm" as-child>
                            <Link :href="tournamentsHref">
                                View
                                <ArrowRight class="size-4" />
                            </Link>
                        </Button>
                    </CardHeader>
                    <CardContent>
                        <div
                            v-if="recentTournaments.length > 0"
                            class="flex flex-col gap-3"
                        >
                            <div
                                v-for="tournament in recentTournaments"
                                :key="tournament.id"
                                class="flex flex-col gap-2 rounded-lg border border-border p-3"
                            >
                                <div
                                    class="flex items-start justify-between gap-2"
                                >
                                    <p
                                        class="truncate text-sm font-semibold text-foreground"
                                    >
                                        {{ tournament.name }}
                                    </p>
                                    <Badge
                                        variant="outline"
                                        :class="
                                            tournamentStatusClass(
                                                tournament.status,
                                            )
                                        "
                                        class="shrink-0 text-[10px]"
                                    >
                                        {{ tournament.status }}
                                    </Badge>
                                </div>
                                <div
                                    class="flex flex-wrap items-center gap-3 text-xs text-muted-foreground tabular-nums"
                                >
                                    <span>
                                        {{ tournament.teamsCount }} teams
                                    </span>
                                    <span>•</span>
                                    <span>
                                        {{ tournament.gamesCount }} games
                                    </span>
                                    <span
                                        v-if="tournament.startDate"
                                        class="flex items-center gap-1"
                                    >
                                        <Calendar class="size-3" />
                                        {{ tournament.startDate }}
                                    </span>
                                </div>
                            </div>
                        </div>
                        <div
                            v-else
                            class="flex flex-col items-center justify-center gap-3 rounded-xl border border-dashed border-border px-4 py-8 text-center"
                        >
                            <Trophy class="size-8 text-muted-foreground/60" />
                            <div class="flex flex-col gap-1">
                                <p class="text-sm font-medium text-foreground">
                                    No tournaments yet
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    Organize multi-team 3x3 competitions and
                                    schedules.
                                </p>
                            </div>
                            <Button size="sm" variant="outline" as-child>
                                <Link :href="tournamentsHref">
                                    <Plus class="size-4" />
                                    Create Tournament
                                </Link>
                            </Button>
                        </div>
                    </CardContent>
                </Card>

                <!-- Quick Directory -->
                <Card>
                    <CardHeader>
                        <CardTitle>Directory</CardTitle>
                        <CardDescription>
                            Quick access to your 3x3 basketball resources.
                        </CardDescription>
                    </CardHeader>
                    <CardContent class="flex flex-col gap-2">
                        <Link
                            :href="teamsHref"
                            class="flex items-center justify-between rounded-lg border border-border px-3 py-2.5 text-sm transition-colors hover:bg-accent"
                        >
                            <span class="flex items-center gap-2.5 font-medium">
                                <Shield class="size-4 text-muted-foreground" />
                                Teams
                            </span>
                            <Badge variant="secondary" class="tabular-nums">
                                {{ summary.teamsCount }}
                            </Badge>
                        </Link>
                        <Link
                            :href="playersHref"
                            class="flex items-center justify-between rounded-lg border border-border px-3 py-2.5 text-sm transition-colors hover:bg-accent"
                        >
                            <span class="flex items-center gap-2.5 font-medium">
                                <Users class="size-4 text-muted-foreground" />
                                Players
                            </span>
                            <Badge variant="secondary" class="tabular-nums">
                                {{ summary.playersCount }}
                            </Badge>
                        </Link>
                        <Link
                            :href="officialsHref"
                            class="flex items-center justify-between rounded-lg border border-border px-3 py-2.5 text-sm transition-colors hover:bg-accent"
                        >
                            <span class="flex items-center gap-2.5 font-medium">
                                <BadgeCheck
                                    class="size-4 text-muted-foreground"
                                />
                                Officials
                            </span>
                            <Badge variant="secondary" class="tabular-nums">
                                {{ summary.officialsCount }}
                            </Badge>
                        </Link>
                    </CardContent>
                </Card>
            </div>
        </div>
    </div>
</template>
