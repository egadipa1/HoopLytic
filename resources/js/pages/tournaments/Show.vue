<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    BookmarkCheck,
    Calendar,
    Edit2,
    MapPin,
    Play,
    Plus,
    Trash2,
    Trophy,
    UserPlus,
    Users,
    X,
} from '@lucide/vue';
import { ref } from 'vue';
import {
    addParticipant,
    addParticipantPlayer,
    createParticipantTeam,
    removeParticipant,
    removeParticipantPlayer,
    saveParticipantForRegular,
    updateParticipantTeam,
} from '@/actions/App/Http/Controllers/TournamentController';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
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
    secondaryColor: string | null;
    logo: string | null;
    isRegularTeam: boolean;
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

const showTeamDialog = ref(false);
const editingTeam = ref<ParticipantTeam | null>(null);
const teamForm = useForm({
    name: '',
    short_name: '',
    primary_color: '#1E40AF',
    secondary_color: '#FFFFFF',
    logo: '',
});

const playerDialogTeam = ref<ParticipantTeam | null>(null);
const playerForm = useForm({
    name: '',
    jersey_number: '',
    position: '',
    is_captain: false,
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

function openCreateTeamDialog(): void {
    editingTeam.value = null;
    teamForm.reset();
    teamForm.clearErrors();
    teamForm.primary_color = '#1E40AF';
    teamForm.secondary_color = '#FFFFFF';
    showTeamDialog.value = true;
}

function openEditTeamDialog(team: ParticipantTeam): void {
    editingTeam.value = team;
    teamForm.clearErrors();
    teamForm.name = team.name;
    teamForm.short_name = team.shortName ?? '';
    teamForm.primary_color = team.primaryColor || '#1E40AF';
    teamForm.secondary_color = team.secondaryColor ?? '';
    teamForm.logo = team.logo ?? '';
    showTeamDialog.value = true;
}

function submitTeamForm(): void {
    const payload = {
        name: teamForm.name,
        short_name: teamForm.short_name.trim() || null,
        primary_color: teamForm.primary_color,
        secondary_color: teamForm.secondary_color.trim() || null,
        logo: teamForm.logo.trim() || null,
    };

    if (editingTeam.value !== null) {
        teamForm.transform(() => payload).patch(
            updateParticipantTeam({
                tournament: props.tournament.id,
                basketballTeam: editingTeam.value.basketballTeamId,
            }).url,
            {
                preserveScroll: true,
                onSuccess: () => {
                    showTeamDialog.value = false;
                },
            },
        );
        return;
    }

    teamForm.transform(() => payload).post(
        createParticipantTeam({ tournament: props.tournament.id }).url,
        {
            preserveScroll: true,
            onSuccess: () => {
                showTeamDialog.value = false;
            },
        },
    );
}

function saveTeamForRegular(team: ParticipantTeam): void {
    router.post(
        saveParticipantForRegular({
            tournament: props.tournament.id,
            basketballTeam: team.basketballTeamId,
        }).url,
        {},
        { preserveScroll: true },
    );
}

function openAddPlayerDialog(team: ParticipantTeam): void {
    playerDialogTeam.value = team;
    playerForm.reset();
    playerForm.clearErrors();
}

function submitPlayerForm(): void {
    if (playerDialogTeam.value === null) {
        return;
    }

    const payload = {
        name: playerForm.name,
        jersey_number: playerForm.jersey_number,
        position: playerForm.position.trim() || null,
        is_captain: playerForm.is_captain,
    };

    playerForm.transform(() => payload).post(
        addParticipantPlayer({
            tournament: props.tournament.id,
            basketballTeam: playerDialogTeam.value.basketballTeamId,
        }).url,
        {
            preserveScroll: true,
            onSuccess: () => {
                playerDialogTeam.value = null;
            },
        },
    );
}

function deleteRosterPlayer(
    team: ParticipantTeam,
    player: ParticipantPlayer,
): void {
    router.delete(
        removeParticipantPlayer({
            tournament: props.tournament.id,
            basketballTeam: team.basketballTeamId,
            player: player.id,
        }).url,
        { preserveScroll: true },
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
                            [
                                tournament.venue,
                                tournament.city,
                                tournament.country,
                            ]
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

        <!-- Participant Management -->
        <div class="flex flex-col gap-4 rounded-xl border border-border bg-card p-5">
            <div
                class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between"
            >
                <div>
                    <h2 class="text-base font-semibold text-foreground">
                        Participating Teams ({{ participants.length }})
                    </h2>
                    <p class="text-xs text-muted-foreground">
                        Create tournament teams, register existing workspace
                        teams, manage rosters, or save a team for Regular Games.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <Button
                        type="button"
                        size="sm"
                        @click="openCreateTeamDialog"
                    >
                        <Plus class="size-3.5" />
                        + Create Tournament Team
                    </Button>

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
                                {{ team.name }} ({{ team.playersCount }}
                                players)
                            </option>
                        </select>
                        <Button
                            type="submit"
                            size="sm"
                            variant="outline"
                            :disabled="participantForm.processing"
                        >
                            Add Existing
                        </Button>
                    </form>
                </div>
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
                    class="flex flex-col justify-between gap-3 rounded-lg border border-border bg-background p-4"
                >
                    <div class="flex flex-col gap-3">
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex min-w-0 items-center gap-2.5">
                                <span
                                    class="size-3 shrink-0 rounded-full"
                                    :style="{
                                        backgroundColor: team.primaryColor,
                                    }"
                                />
                                <span
                                    class="truncate font-semibold text-foreground"
                                >
                                    {{ team.name }}
                                </span>
                                <Badge variant="outline" class="text-[10px]">
                                    {{ team.status }}
                                </Badge>
                                <Badge
                                    v-if="team.isRegularTeam"
                                    variant="secondary"
                                    class="text-[10px]"
                                >
                                    Regular Ready
                                </Badge>
                            </div>

                            <div class="flex shrink-0 items-center gap-1">
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    class="h-7 px-2"
                                    @click="openEditTeamDialog(team)"
                                >
                                    <Edit2 class="size-3.5" />
                                </Button>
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
                        </div>

                        <div class="border-t border-border pt-2">
                            <div
                                class="mb-1.5 flex items-center justify-between"
                            >
                                <p
                                    class="flex items-center gap-1 text-[11px] font-semibold text-muted-foreground uppercase"
                                >
                                    <Users class="size-3" />
                                    Roster ({{ team.players.length }})
                                </p>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    class="h-6 px-2 text-xs"
                                    @click="openAddPlayerDialog(team)"
                                >
                                    <UserPlus class="size-3" />
                                    Add Player
                                </Button>
                            </div>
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
                                    class="gap-1 pr-1 text-[11px]"
                                >
                                    <span>
                                        #{{ player.jerseyNumber }}
                                        {{ player.name }}
                                    </span>
                                    <button
                                        type="button"
                                        class="ml-0.5 rounded p-0.5 text-muted-foreground hover:text-destructive"
                                        title="Remove player"
                                        @click="
                                            deleteRosterPlayer(team, player)
                                        "
                                    >
                                        <X class="size-2.5" />
                                    </button>
                                </Badge>
                            </div>
                        </div>
                    </div>

                    <div
                        v-if="!team.isRegularTeam"
                        class="border-t border-border pt-2"
                    >
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            class="w-full text-xs"
                            @click="saveTeamForRegular(team)"
                        >
                            <BookmarkCheck class="size-3.5" />
                            Save for Regular Games
                        </Button>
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
                        <div
                            class="flex items-center gap-2 text-xs text-muted-foreground"
                        >
                            <span v-if="game.gameNumber">
                                #{{ game.gameNumber }}
                            </span>
                            <Badge variant="outline" class="text-[10px]">
                                {{ game.status }}
                            </Badge>
                        </div>
                        <div
                            class="mt-1.5 flex items-center gap-2 text-sm font-semibold"
                        >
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

        <!-- Create / Edit Tournament Team Dialog -->
        <Dialog v-model:open="showTeamDialog">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {{
                            editingTeam
                                ? 'Edit Participant Team'
                                : 'Create Tournament Team'
                        }}
                    </DialogTitle>
                    <DialogDescription>
                        {{
                            editingTeam
                                ? 'Update this participating team identity. Existing match snapshots remain unchanged.'
                                : 'Create a basketball team scoped to this tournament.'
                        }}
                    </DialogDescription>
                </DialogHeader>

                <form
                    class="flex flex-col gap-4 py-2"
                    @submit.prevent="submitTeamForm"
                >
                    <div>
                        <Label for="pt-name">Team Name</Label>
                        <Input
                            id="pt-name"
                            v-model="teamForm.name"
                            required
                            placeholder="e.g., Surabaya Sharks"
                            class="mt-1"
                        />
                        <p
                            v-if="teamForm.errors.name"
                            class="mt-1 text-xs text-destructive"
                        >
                            {{ teamForm.errors.name }}
                        </p>
                    </div>

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div>
                            <Label for="pt-short">Short (Max 5)</Label>
                            <Input
                                id="pt-short"
                                v-model="teamForm.short_name"
                                maxlength="5"
                                placeholder="SBS"
                                class="mt-1 uppercase"
                            />
                        </div>
                        <div>
                            <Label for="pt-primary">Primary Color</Label>
                            <div class="mt-1 flex items-center gap-2">
                                <input
                                    id="pt-primary"
                                    v-model="teamForm.primary_color"
                                    type="color"
                                    class="h-9 w-11 cursor-pointer rounded border border-input bg-background p-0.5"
                                />
                                <Input
                                    v-model="teamForm.primary_color"
                                    class="font-mono text-xs uppercase"
                                />
                            </div>
                        </div>
                        <div>
                            <Label for="pt-secondary">Secondary</Label>
                            <div class="mt-1 flex items-center gap-2">
                                <input
                                    id="pt-secondary"
                                    v-model="teamForm.secondary_color"
                                    type="color"
                                    class="h-9 w-11 cursor-pointer rounded border border-input bg-background p-0.5"
                                />
                                <Input
                                    v-model="teamForm.secondary_color"
                                    class="font-mono text-xs uppercase"
                                />
                            </div>
                        </div>
                    </div>

                    <DialogFooter class="pt-2">
                        <Button
                            type="button"
                            variant="outline"
                            @click="showTeamDialog = false"
                        >
                            Cancel
                        </Button>
                        <Button type="submit" :disabled="teamForm.processing">
                            {{
                                teamForm.processing
                                    ? 'Saving...'
                                    : editingTeam
                                      ? 'Update Team'
                                      : 'Create & Register'
                            }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Add Player to Participant Roster Dialog -->
        <Dialog
            :open="playerDialogTeam !== null"
            @update:open="(open) => { if (!open) playerDialogTeam = null; }"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        Add Player to {{ playerDialogTeam?.name }}
                    </DialogTitle>
                    <DialogDescription>
                        Register a player in this tournament team's roster.
                    </DialogDescription>
                </DialogHeader>

                <form
                    class="flex flex-col gap-4 py-2"
                    @submit.prevent="submitPlayerForm"
                >
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div class="sm:col-span-2">
                            <Label for="pp-name">Player Name</Label>
                            <Input
                                id="pp-name"
                                v-model="playerForm.name"
                                required
                                placeholder="Player Name"
                                class="mt-1"
                            />
                            <p
                                v-if="playerForm.errors.name"
                                class="mt-1 text-xs text-destructive"
                            >
                                {{ playerForm.errors.name }}
                            </p>
                        </div>
                        <div>
                            <Label for="pp-jersey">Jersey #</Label>
                            <Input
                                id="pp-jersey"
                                v-model="playerForm.jersey_number"
                                required
                                maxlength="4"
                                placeholder="11"
                                class="mt-1"
                            />
                            <p
                                v-if="playerForm.errors.jersey_number"
                                class="mt-1 text-xs text-destructive"
                            >
                                {{ playerForm.errors.jersey_number }}
                            </p>
                        </div>
                    </div>

                    <div>
                        <Label for="pp-position">Position (Optional)</Label>
                        <Input
                            id="pp-position"
                            v-model="playerForm.position"
                            placeholder="Guard / Forward"
                            class="mt-1"
                        />
                    </div>

                    <label class="flex items-center gap-2 text-sm">
                        <Checkbox
                            :checked="playerForm.is_captain"
                            @update:checked="(val: boolean) => (playerForm.is_captain = val)"
                        />
                        <span>Team Captain</span>
                    </label>

                    <DialogFooter class="pt-2">
                        <Button
                            type="button"
                            variant="outline"
                            @click="playerDialogTeam = null"
                        >
                            Cancel
                        </Button>
                        <Button type="submit" :disabled="playerForm.processing">
                            {{ playerForm.processing ? 'Adding...' : 'Add Player' }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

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
