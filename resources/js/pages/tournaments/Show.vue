<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    Calendar,
    MapPin,
    Play,
    Plus,
    Trash2,
    Trophy,
    Users,
} from '@lucide/vue';
import { ref } from 'vue';
import {
    addParticipant,
    removeParticipant,
} from '@/actions/App/Http/Controllers/TournamentController';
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
    live as liveGame,
    show as showGame,
} from '@/routes/games';
import { index as tournamentsIndex } from '@/routes/tournaments';
import type { Team } from '@/types';

interface ParticipantPlayer {
    id: number;
    name: string;
    jerseyNumber: string;
    position: string | null;
    isCaptain: boolean;
}

interface ParticipantTeam {
    registrationId: number;
    basketballTeamId: number;
    name: string;
    shortName: string | null;
    primaryColor: string;
    status: string;
    players: ParticipantPlayer[];
}

interface AvailableTeam {
    id: number;
    name: string;
    shortName: string | null;
    primaryColor: string;
    playersCount: number;
}

interface TournamentGame {
    id: number;
    gameNumber: string | null;
    status: string;
    scheduledAt: string | null;
    venue: string | null;
    court: string | null;
    teamAName: string;
    teamAScore: number;
    teamAColor: string;
    teamBName: string;
    teamBScore: number;
    teamBColor: string;
}

const props = defineProps<{
    tournament: {
        id: number;
        name: string;
        description: string | null;
        startDate: string | null;
        endDate: string | null;
        venue: string | null;
        city: string | null;
        country: string | null;
        status: string;
    };
    participants: ParticipantTeam[];
    availableTeams: AvailableTeam[];
    games: TournamentGame[];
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
                title: 'Tournaments',
                href: props.currentTeam
                    ? tournamentsIndex(props.currentTeam.slug).url
                    : '#',
            },
            { title: 'Details', href: '#' },
        ],
    }),
});

const participantForm = useForm({
    basketball_team_id: props.availableTeams[0]?.id ?? 0,
});

const participantToRemove = ref<ParticipantTeam | null>(null);
const removing = ref(false);

function submitAddParticipant(): void {
    if (!participantForm.basketball_team_id) {
        return;
    }

    participantForm.post(
        addParticipant({ tournament: props.tournament.id }).url,
        {
            preserveScroll: true,
            onSuccess: () => {
                participantForm.reset();
            },
        },
    );
}

function confirmRemoveParticipant(): void {
    if (participantToRemove.value === null) {
        return;
    }

    removing.value = true;
    router.delete(
        removeParticipant({
            tournament: props.tournament.id,
            basketballTeam: participantToRemove.value.basketballTeamId,
        }).url,
        {
            preserveScroll: true,
            onFinish: () => {
                removing.value = false;
                participantToRemove.value = null;
            },
        },
    );
}
</script>

<template>
    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <Head :title="tournament.name" />

        <!-- Tournament Header -->
        <div
            class="flex flex-col gap-4 rounded-xl border border-border bg-card p-5 sm:flex-row sm:items-start sm:justify-between"
        >
            <div class="flex flex-col gap-2">
                <div class="flex flex-wrap items-center gap-2">
                    <Trophy class="size-5 text-amber-500" />
                    <h1 class="text-2xl font-bold text-foreground">
                        {{ tournament.name }}
                    </h1>
                    <Badge variant="outline">{{ tournament.status }}</Badge>
                </div>
                <p
                    v-if="tournament.description"
                    class="max-w-2xl text-sm text-muted-foreground"
                >
                    {{ tournament.description }}
                </p>
                <div
                    class="flex flex-wrap items-center gap-4 text-xs text-muted-foreground"
                >
                    <span
                        v-if="tournament.startDate"
                        class="inline-flex items-center gap-1"
                    >
                        <Calendar class="size-3.5" />
                        {{ tournament.startDate }}
                        <template v-if="tournament.endDate">
                            – {{ tournament.endDate }}
                        </template>
                    </span>
                    <span
                        v-if="tournament.venue || tournament.city"
                        class="inline-flex items-center gap-1"
                    >
                        <MapPin class="size-3.5" />
                        {{
                            [tournament.venue, tournament.city, tournament.country]
                                .filter(Boolean)
                                .join(', ')
                        }}
                    </span>
                </div>
            </div>

            <div class="flex shrink-0 flex-wrap gap-2">
                <Button as-child>
                    <Link
                        :href="
                            createGame(
                                {},
                                { query: { tournament_id: tournament.id } },
                            )
                        "
                    >
                        <Plus class="size-4" />
                        + Create Game
                    </Link>
                </Button>
            </div>
        </div>

        <!-- Participant Registration -->
        <div class="flex flex-col gap-4 rounded-xl border border-border bg-card p-5">
            <div
                class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
            >
                <div>
                    <h2 class="text-base font-semibold text-foreground">
                        Participating Teams ({{ participants.length }})
                    </h2>
                    <p class="text-xs text-muted-foreground">
                        Register your Basketball Teams to make them eligible for
                        tournament matches.
                    </p>
                </div>

                <form
                    v-if="availableTeams.length > 0"
                    class="flex items-center gap-2"
                    @submit.prevent="submitAddParticipant"
                >
                    <select
                        v-model="participantForm.basketball_team_id"
                        class="h-9 rounded-md border border-input bg-background px-3 text-sm text-foreground"
                    >
                        <option
                            v-for="team in availableTeams"
                            :key="team.id"
                            :value="team.id"
                        >
                            {{ team.name }} ({{ team.playersCount }} players)
                        </option>
                    </select>
                    <Button
                        type="submit"
                        size="sm"
                        :disabled="participantForm.processing"
                    >
                        <Plus class="size-3.5" />
                        Add Participant
                    </Button>
                </form>
            </div>

            <div
                v-if="participants.length === 0"
                class="rounded-lg border border-dashed border-border py-8 text-center text-sm text-muted-foreground"
            >
                No participating teams registered yet.
            </div>

            <div
                v-else
                class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3"
            >
                <div
                    v-for="team in participants"
                    :key="team.registrationId"
                    class="flex flex-col gap-3 rounded-lg border border-border bg-background p-4"
                >
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex min-w-0 items-center gap-2.5">
                            <span
                                class="size-3 shrink-0 rounded-full"
                                :style="{ backgroundColor: team.primaryColor }"
                            />
                            <span class="truncate font-semibold text-foreground">
                                {{ team.name }}
                            </span>
                            <Badge variant="outline" class="text-[10px]">
                                {{ team.status }}
                            </Badge>
                        </div>

                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="h-7 px-2 text-destructive hover:text-destructive"
                            @click="participantToRemove = team"
                        >
                            <Trash2 class="size-3.5" />
                        </Button>
                    </div>

                    <div class="border-t border-border pt-2">
                        <p
                            class="mb-1.5 flex items-center gap-1 text-[11px] font-semibold text-muted-foreground uppercase"
                        >
                            <Users class="size-3" />
                            Roster ({{ team.players.length }})
                        </p>
                        <div
                            v-if="team.players.length === 0"
                            class="text-xs text-muted-foreground"
                        >
                            No players in roster.
                        </div>
                        <div v-else class="flex flex-wrap gap-1.5">
                            <Badge
                                v-for="player in team.players"
                                :key="player.id"
                                variant="secondary"
                                class="text-[11px]"
                            >
                                #{{ player.jerseyNumber }} {{ player.name }}
                            </Badge>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tournament Matches -->
        <div class="flex flex-col gap-4 rounded-xl border border-border bg-card p-5">
            <div class="flex items-center justify-between">
                <h2 class="text-base font-semibold text-foreground">
                    Tournament Games ({{ games.length }})
                </h2>
            </div>

            <div
                v-if="games.length === 0"
                class="rounded-lg border border-dashed border-border py-8 text-center text-sm text-muted-foreground"
            >
                No games scheduled in this tournament yet.
            </div>

            <div v-else class="grid grid-cols-1 gap-3 md:grid-cols-2">
                <div
                    v-for="game in games"
                    :key="game.id"
                    class="flex items-center justify-between gap-3 rounded-lg border border-border bg-background p-4"
                >
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-2 text-xs text-muted-foreground">
                            <span v-if="game.gameNumber">#{{ game.gameNumber }}</span>
                            <Badge variant="outline" class="text-[10px]">
                                {{ game.status }}
                            </Badge>
                        </div>
                        <div class="mt-1.5 flex items-center gap-2 text-sm font-semibold">
                            <span>{{ game.teamAName }}</span>
                            <span class="font-mono text-muted-foreground">
                                {{ game.teamAScore }} - {{ game.teamBScore }}
                            </span>
                            <span>{{ game.teamBName }}</span>
                        </div>
                    </div>

                    <div class="flex shrink-0 items-center gap-1.5">
                        <Button as-child variant="outline" size="sm">
                            <Link :href="showGame({ game: game.id })">
                                Details
                            </Link>
                        </Button>
                        <Button as-child size="sm">
                            <Link :href="liveGame({ game: game.id })">
                                <Play class="size-3.5" />
                                Live
                            </Link>
                        </Button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Remove Participant Confirmation Dialog -->
        <Dialog
            :open="participantToRemove !== null"
            @update:open="(open) => { if (!open) participantToRemove = null; }"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        Remove {{ participantToRemove?.name }}?
                    </DialogTitle>
                    <DialogDescription>
                        This removes the team from this tournament's participant
                        list. Teams already assigned to tournament matches
                        cannot be removed.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="participantToRemove = null"
                    >
                        Cancel
                    </Button>
                    <Button
                        type="button"
                        variant="destructive"
                        :disabled="removing"
                        @click="confirmRemoveParticipant"
                    >
                        {{ removing ? 'Removing...' : 'Remove Participant' }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
