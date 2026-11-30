<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Edit2, Plus, Search, Star, Trash2, Users } from '@lucide/vue';
import { ref } from 'vue';
import {
    destroy as destroyPlayer,
    store as storePlayer,
    update as updatePlayer,
} from '@/actions/App/Http/Controllers/PlayerController';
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
import { index as basketballTeamsIndex } from '@/routes/basketball-teams';
import { index as playersIndex } from '@/routes/players';
import type { Team } from '@/types';

interface TeamOption {
    id: number;
    name: string;
    shortName: string | null;
    primaryColor: string;
}

interface PlayerItem {
    id: number;
    basketballTeamId: number;
    teamName: string;
    teamShortName: string | null;
    teamColor: string;
    name: string;
    jerseyNumber: string;
    position: string | null;
    isCaptain: boolean;
    photo: string | null;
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
                title: 'Players',
                href: props.currentTeam
                    ? playersIndex(props.currentTeam.slug).url
                    : '#',
            },
        ],
    }),
});

const props = defineProps<{
    players: PlayerItem[];
    teams: TeamOption[];
    filters: {
        search: string;
        basketball_team_id: number | null;
    };
}>();

const search = ref(props.filters.search);
const teamFilter = ref<number | null>(props.filters.basketball_team_id);
const showFormDialog = ref(false);
const editingPlayer = ref<PlayerItem | null>(null);
const playerToDelete = ref<PlayerItem | null>(null);
const deleting = ref(false);

const form = useForm({
    basketball_team_id: props.teams[0]?.id ?? 0,
    name: '',
    jersey_number: '',
    position: '',
    is_captain: false,
});

function applyFilters(): void {
    const query: Record<string, string | number> = {};
    if (search.value.trim()) {
        query.search = search.value.trim();
    }
    if (teamFilter.value !== null) {
        query.basketball_team_id = teamFilter.value;
    }

    router.get(playersIndex().url, query, {
        preserveState: true,
        replace: true,
    });
}

function openCreateDialog(): void {
    editingPlayer.value = null;
    form.reset();
    form.clearErrors();
    form.basketball_team_id =
        teamFilter.value ?? props.teams[0]?.id ?? 0;
    showFormDialog.value = true;
}

function openEditDialog(player: PlayerItem): void {
    editingPlayer.value = player;
    form.clearErrors();
    form.basketball_team_id = player.basketballTeamId;
    form.name = player.name;
    form.jersey_number = player.jerseyNumber;
    form.position = player.position ?? '';
    form.is_captain = player.isCaptain;
    showFormDialog.value = true;
}

function submitForm(): void {
    const payload = {
        basketball_team_id: form.basketball_team_id,
        name: form.name,
        jersey_number: form.jersey_number,
        position: form.position.trim() || null,
        is_captain: form.is_captain,
    };

    if (editingPlayer.value !== null) {
        form.transform(() => payload).patch(
            updatePlayer({ player: editingPlayer.value.id }).url,
            {
                preserveScroll: true,
                onSuccess: () => {
                    showFormDialog.value = false;
                },
            },
        );
        return;
    }

    form.transform(() => payload).post(storePlayer().url, {
        preserveScroll: true,
        onSuccess: () => {
            showFormDialog.value = false;
        },
    });
}

function confirmDelete(): void {
    if (playerToDelete.value === null) {
        return;
    }

    deleting.value = true;
    router.delete(destroyPlayer({ player: playerToDelete.value.id }).url, {
        preserveScroll: true,
        onFinish: () => {
            deleting.value = false;
            playerToDelete.value = null;
        },
    });
}
</script>

<template>
    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <Head title="Players" />

        <!-- Header -->
        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <div>
                <h1
                    class="text-2xl font-bold tracking-tight text-foreground"
                >
                    Players
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Manage master player profiles and jersey numbers per
                    basketball team.
                </p>
            </div>
            <Button
                type="button"
                :disabled="teams.length === 0"
                @click="openCreateDialog"
            >
                <Plus class="size-4" />
                + Add Player
            </Button>
        </div>

        <!-- Warning if no teams exist -->
        <div
            v-if="teams.length === 0"
            class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-500/40 bg-amber-500/10 px-4 py-3 text-sm"
        >
            <span>
                You must create at least one Basketball Team before adding
                players.
            </span>
            <Button as-child size="sm" variant="outline">
                <Link :href="basketballTeamsIndex()">Go to Teams</Link>
            </Button>
        </div>

        <!-- Filters -->
        <form
            class="flex flex-wrap items-center gap-2"
            @submit.prevent="applyFilters"
        >
            <div class="relative min-w-[220px] flex-1 sm:max-w-xs">
                <Search
                    class="absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                />
                <Input
                    v-model="search"
                    placeholder="Search player or jersey..."
                    class="pl-8"
                />
            </div>

            <select
                v-model="teamFilter"
                class="h-9 rounded-md border border-input bg-background px-3 text-sm text-foreground"
                @change="applyFilters"
            >
                <option :value="null">All Basketball Teams</option>
                <option
                    v-for="team in teams"
                    :key="team.id"
                    :value="team.id"
                >
                    {{ team.name }}
                </option>
            </select>

            <Button type="submit" variant="outline">Filter</Button>
        </form>

        <!-- Empty State -->
        <div
            v-if="players.length === 0"
            class="flex flex-col items-center justify-center rounded-xl border border-dashed border-border bg-card px-6 py-14 text-center"
        >
            <div
                class="flex size-12 items-center justify-center rounded-full bg-muted text-muted-foreground"
            >
                <Users class="size-6" />
            </div>
            <h2 class="mt-4 text-base font-semibold text-foreground">
                No players found
            </h2>
            <p class="mt-1 max-w-md text-sm text-muted-foreground">
                Add players to your basketball teams so they can be selected
                when setting up 3x3 games.
            </p>
            <Button
                v-if="teams.length > 0"
                type="button"
                class="mt-5"
                @click="openCreateDialog"
            >
                <Plus class="size-4" />
                + Add Player
            </Button>
        </div>

        <!-- Players Table -->
        <div
            v-else
            class="overflow-x-auto rounded-xl border border-border bg-card"
        >
            <table class="w-full text-left text-sm">
                <thead class="border-b border-border bg-muted/40 text-xs text-muted-foreground">
                    <tr>
                        <th class="px-4 py-3 font-semibold">Jersey</th>
                        <th class="px-4 py-3 font-semibold">Player</th>
                        <th class="px-4 py-3 font-semibold">Team</th>
                        <th class="px-4 py-3 font-semibold">Position</th>
                        <th class="px-4 py-3 text-right font-semibold">
                            Actions
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <tr v-for="player in players" :key="player.id">
                        <td class="px-4 py-3">
                            <span
                                class="inline-flex size-8 items-center justify-center rounded-md text-xs font-bold text-white"
                                :style="{ backgroundColor: player.teamColor }"
                            >
                                #{{ player.jerseyNumber }}
                            </span>
                        </td>
                        <td class="px-4 py-3 font-medium text-foreground">
                            <div class="flex items-center gap-2">
                                <span>{{ player.name }}</span>
                                <Badge
                                    v-if="player.isCaptain"
                                    variant="outline"
                                    class="gap-1 text-[10px]"
                                >
                                    <Star class="size-2.5" />
                                    Captain
                                </Badge>
                            </div>
                        </td>
                        <td class="px-4 py-3 text-muted-foreground">
                            <div class="flex items-center gap-2">
                                <span
                                    class="size-2.5 rounded-full"
                                    :style="{
                                        backgroundColor: player.teamColor,
                                    }"
                                />
                                <span>{{ player.teamName }}</span>
                            </div>
                        </td>
                        <td class="px-4 py-3 text-muted-foreground">
                            {{ player.position || '—' }}
                        </td>
                        <td class="px-4 py-3 text-right">
                            <div class="inline-flex items-center gap-1">
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    @click="openEditDialog(player)"
                                >
                                    <Edit2 class="size-3.5" />
                                    Edit
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    class="text-destructive hover:text-destructive"
                                    @click="playerToDelete = player"
                                >
                                    <Trash2 class="size-3.5" />
                                    Delete
                                </Button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Add / Edit Player Dialog -->
        <Dialog v-model:open="showFormDialog">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {{ editingPlayer ? 'Edit Player' : 'Add Player' }}
                    </DialogTitle>
                    <DialogDescription>
                        Every master player must belong to a Basketball Team
                        with a unique jersey number within that team.
                    </DialogDescription>
                </DialogHeader>

                <form
                    class="flex flex-col gap-4 py-2"
                    @submit.prevent="submitForm"
                >
                    <div>
                        <Label for="player-team">Basketball Team</Label>
                        <select
                            id="player-team"
                            v-model="form.basketball_team_id"
                            required
                            class="mt-1 block h-9 w-full rounded-md border border-input bg-background px-3 text-sm text-foreground"
                        >
                            <option
                                v-for="team in teams"
                                :key="team.id"
                                :value="team.id"
                            >
                                {{ team.name }}
                            </option>
                        </select>
                        <p
                            v-if="form.errors.basketball_team_id"
                            class="mt-1 text-xs text-destructive"
                        >
                            {{ form.errors.basketball_team_id }}
                        </p>
                    </div>

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div class="sm:col-span-2">
                            <Label for="player-name">Player Name</Label>
                            <Input
                                id="player-name"
                                v-model="form.name"
                                required
                                placeholder="e.g., Andi Pratama"
                                class="mt-1"
                            />
                            <p
                                v-if="form.errors.name"
                                class="mt-1 text-xs text-destructive"
                            >
                                {{ form.errors.name }}
                            </p>
                        </div>

                        <div>
                            <Label for="player-jersey">Jersey #</Label>
                            <Input
                                id="player-jersey"
                                v-model="form.jersey_number"
                                required
                                maxlength="4"
                                placeholder="7"
                                class="mt-1"
                            />
                            <p
                                v-if="form.errors.jersey_number"
                                class="mt-1 text-xs text-destructive"
                            >
                                {{ form.errors.jersey_number }}
                            </p>
                        </div>
                    </div>

                    <div>
                        <Label for="player-position">Position (Optional)</Label>
                        <Input
                            id="player-position"
                            v-model="form.position"
                            placeholder="e.g., Guard / Forward"
                            class="mt-1"
                        />
                        <p
                            v-if="form.errors.position"
                            class="mt-1 text-xs text-destructive"
                        >
                            {{ form.errors.position }}
                        </p>
                    </div>

                    <label class="flex items-center gap-2 text-sm">
                        <Checkbox
                            :checked="form.is_captain"
                            @update:checked="(val: boolean) => (form.is_captain = val)"
                        />
                        <span>Team Captain</span>
                    </label>

                    <DialogFooter class="pt-2">
                        <Button
                            type="button"
                            variant="outline"
                            @click="showFormDialog = false"
                        >
                            Cancel
                        </Button>
                        <Button type="submit" :disabled="form.processing">
                            {{
                                form.processing
                                    ? 'Saving...'
                                    : editingPlayer
                                      ? 'Update Player'
                                      : 'Add Player'
                            }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Delete Confirmation Dialog -->
        <Dialog
            :open="playerToDelete !== null"
            @update:open="(open) => { if (!open) playerToDelete = null; }"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        Delete {{ playerToDelete?.name }}?
                    </DialogTitle>
                    <DialogDescription>
                        This removes the player from active rosters while
                        preserving all historical match snapshots.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="playerToDelete = null"
                    >
                        Cancel
                    </Button>
                    <Button
                        type="button"
                        variant="destructive"
                        :disabled="deleting"
                        @click="confirmDelete"
                    >
                        {{ deleting ? 'Deleting...' : 'Delete Player' }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
