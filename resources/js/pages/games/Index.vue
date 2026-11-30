<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Activity,
    Edit2,
    Eye,
    MapPin,
    Play,
    Plus,
    Target,
    Trash2,
} from '@lucide/vue';
import { ref } from 'vue';
import { destroy as destroyGame } from '@/actions/App/Http/Controllers/GameController';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { dashboard } from '@/routes';
import {
    create as createGame,
    edit as editGame,
    index as gamesIndex,
    live as liveGame,
    shotZoneReport,
    show as showGame,
} from '@/routes/games';
import type { Team } from '@/types';

interface GameListItem {
    id: number;
    gameNumber: string | null;
    competitionName: string | null;
    tournamentId: number | null;
    tournamentName: string | null;
    gameMode: string;
    status: string;
    scheduledAt: string | null;
    venue: string | null;
    court: string | null;
    canEditSetup: boolean;
    canDelete: boolean;
    teamA: {
        name: string;
        shortName: string | null;
        color: string;
        score: number;
    } | null;
    teamB: {
        name: string;
        shortName: string | null;
        color: string;
        score: number;
    } | null;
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
        ],
    }),
});

const props = defineProps<{
    games: GameListItem[];
    filters: {
        status: string;
    };
    statuses: string[];
}>();

const statusFilter = ref(props.filters.status);
const gameToDelete = ref<GameListItem | null>(null);
const deleting = ref(false);

function applyStatusFilter(): void {
    router.get(
        gamesIndex().url,
        statusFilter.value ? { status: statusFilter.value } : {},
        { preserveState: true, replace: true },
    );
}

function confirmDelete(): void {
    if (gameToDelete.value === null) {
        return;
    }

    deleting.value = true;
    router.delete(destroyGame({ game: gameToDelete.value.id }).url, {
        preserveScroll: true,
        onFinish: () => {
            deleting.value = false;
            gameToDelete.value = null;
        },
    });
}
</script>

<template>
    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <Head title="Games" />

        <!-- Header -->
        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <div>
                <h1
                    class="text-2xl font-bold tracking-tight text-foreground"
                >
                    Games
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Set up Regular or Tournament 3x3 games, manage rosters, and
                    launch the Live Game scorer console.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <Button variant="outline" as-child>
                    <Link :href="shotZoneReport()">
                        <Target class="size-4" />
                        Shot Zone Report
                    </Link>
                </Button>
                <Button as-child>
                    <Link :href="createGame()">
                        <Plus class="size-4" />
                        + Create Game
                    </Link>
                </Button>
            </div>
        </div>

        <!-- Status Filter -->
        <div class="flex items-center gap-2">
            <select
                v-model="statusFilter"
                class="h-9 rounded-md border border-input bg-background px-3 text-sm text-foreground"
                @change="applyStatusFilter"
            >
                <option value="">All Statuses</option>
                <option
                    v-for="status in statuses"
                    :key="status"
                    :value="status"
                >
                    {{ status }}
                </option>
            </select>
        </div>

        <!-- Empty State -->
        <div
            v-if="games.length === 0"
            class="flex flex-col items-center justify-center rounded-xl border border-dashed border-border bg-card px-6 py-14 text-center"
        >
            <div
                class="flex size-12 items-center justify-center rounded-full bg-muted text-muted-foreground"
            >
                <Activity class="size-6" />
            </div>
            <h2 class="mt-4 text-base font-semibold text-foreground">
                No games yet
            </h2>
            <p class="mt-1 max-w-md text-sm text-muted-foreground">
                Create a Regular or Tournament 3x3 game to configure teams,
                rosters, and start live scoring.
            </p>
            <Button as-child class="mt-5">
                <Link :href="createGame()">
                    <Plus class="size-4" />
                    + Create Game
                </Link>
            </Button>
        </div>

        <!-- Games List -->
        <div v-else class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            <div
                v-for="game in games"
                :key="game.id"
                class="flex flex-col justify-between gap-4 rounded-xl border border-border bg-card p-5"
            >
                <div class="flex flex-col gap-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2 text-xs text-muted-foreground">
                            <span class="font-semibold text-foreground">
                                {{
                                    game.competitionName ||
                                    (game.gameMode === 'TOURNAMENT'
                                        ? 'Tournament Match'
                                        : 'Regular Match')
                                }}
                            </span>
                            <span v-if="game.gameNumber">
                                • #{{ game.gameNumber }}
                            </span>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <Badge variant="outline" class="text-[11px]">
                                {{ game.gameMode }}
                            </Badge>
                            <Badge variant="secondary" class="text-[11px]">
                                {{ game.status }}
                            </Badge>
                        </div>
                    </div>

                    <div class="grid grid-cols-[1fr_auto_1fr] items-center gap-3">
                        <div class="flex min-w-0 items-center gap-2">
                            <span
                                class="size-3 shrink-0 rounded-full"
                                :style="{
                                    backgroundColor:
                                        game.teamA?.color ?? '#1E40AF',
                                }"
                            />
                            <span class="truncate font-semibold text-foreground">
                                {{ game.teamA?.name ?? 'Team A' }}
                            </span>
                        </div>

                        <div class="font-mono text-lg font-bold tabular-nums">
                            {{ game.teamA?.score ?? 0 }} –
                            {{ game.teamB?.score ?? 0 }}
                        </div>

                        <div
                            class="flex min-w-0 items-center justify-end gap-2 text-right"
                        >
                            <span class="truncate font-semibold text-foreground">
                                {{ game.teamB?.name ?? 'Team B' }}
                            </span>
                            <span
                                class="size-3 shrink-0 rounded-full"
                                :style="{
                                    backgroundColor:
                                        game.teamB?.color ?? '#DC2626',
                                }"
                            />
                        </div>
                    </div>

                    <div
                        v-if="game.venue || game.court"
                        class="flex items-center gap-1.5 text-xs text-muted-foreground"
                    >
                        <MapPin class="size-3.5" />
                        <span>
                            {{
                                [game.venue, game.court]
                                    .filter(Boolean)
                                    .join(' • ')
                            }}
                        </span>
                    </div>
                </div>

                <div
                    class="flex flex-wrap items-center justify-between gap-2 border-t border-border pt-3"
                >
                    <div class="flex items-center gap-1.5">
                        <Button as-child variant="outline" size="sm">
                            <Link :href="showGame({ game: game.id })">
                                <Eye class="size-3.5" />
                                Details
                            </Link>
                        </Button>
                        <Button
                            v-if="game.canEditSetup"
                            as-child
                            variant="ghost"
                            size="sm"
                        >
                            <Link :href="editGame({ game: game.id })">
                                <Edit2 class="size-3.5" />
                                Edit
                            </Link>
                        </Button>
                        <Button
                            v-if="game.canDelete"
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="text-destructive hover:text-destructive"
                            @click="gameToDelete = game"
                        >
                            <Trash2 class="size-3.5" />
                            Delete
                        </Button>
                    </div>

                    <Button as-child size="sm">
                        <Link :href="liveGame({ game: game.id })">
                            <Play class="size-3.5" />
                            Live Game
                        </Link>
                    </Button>
                </div>
            </div>
        </div>

        <!-- Delete Confirmation Dialog -->
        <Dialog
            :open="gameToDelete !== null"
            @update:open="(open) => { if (!open) gameToDelete = null; }"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Delete Game?</DialogTitle>
                    <DialogDescription>
                        Only unstarted games without play records can be
                        deleted. This action cannot be undone.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="gameToDelete = null"
                    >
                        Cancel
                    </Button>
                    <Button
                        type="button"
                        variant="destructive"
                        :disabled="deleting"
                        @click="confirmDelete"
                    >
                        {{ deleting ? 'Deleting...' : 'Delete Game' }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
