<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    Calendar,
    Edit2,
    Eye,
    MapPin,
    Plus,
    Trash2,
    Trophy,
} from '@lucide/vue';
import { ref } from 'vue';
import {
    destroy as destroyTournament,
    store as storeTournament,
    update as updateTournament,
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dashboard } from '@/routes';
import {
    index as tournamentsIndex,
    show as tournamentShow,
} from '@/routes/tournaments';
import type { Team } from '@/types';

interface TournamentItem {
    id: number;
    name: string;
    description: string | null;
    startDate: string | null;
    endDate: string | null;
    venue: string | null;
    city: string | null;
    country: string | null;
    status: string;
    teamsCount: number;
    gamesCount: number;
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
                title: 'Tournaments',
                href: props.currentTeam
                    ? tournamentsIndex(props.currentTeam.slug).url
                    : '#',
            },
        ],
    }),
});

const props = defineProps<{
    tournaments: TournamentItem[];
    statuses: string[];
}>();

const showFormDialog = ref(false);
const editingTournament = ref<TournamentItem | null>(null);
const tournamentToDelete = ref<TournamentItem | null>(null);
const deleting = ref(false);

const form = useForm({
    name: '',
    description: '',
    start_date: '',
    end_date: '',
    venue: '',
    city: '',
    country: '',
    status: props.statuses[0] ?? 'DRAFT',
});

function openCreateDialog(): void {
    editingTournament.value = null;
    form.reset();
    form.clearErrors();
    form.status = props.statuses[0] ?? 'DRAFT';
    showFormDialog.value = true;
}

function openEditDialog(tournament: TournamentItem): void {
    editingTournament.value = tournament;
    form.clearErrors();
    form.name = tournament.name;
    form.description = tournament.description ?? '';
    form.start_date = tournament.startDate ?? '';
    form.end_date = tournament.endDate ?? '';
    form.venue = tournament.venue ?? '';
    form.city = tournament.city ?? '';
    form.country = tournament.country ?? '';
    form.status = tournament.status;
    showFormDialog.value = true;
}

function submitForm(): void {
    const payload = {
        name: form.name,
        description: form.description.trim() || null,
        start_date: form.start_date || null,
        end_date: form.end_date || null,
        venue: form.venue.trim() || null,
        city: form.city.trim() || null,
        country: form.country.trim() || null,
        status: form.status,
    };

    if (editingTournament.value !== null) {
        form.transform(() => payload).patch(
            updateTournament({ tournament: editingTournament.value.id }).url,
            {
                preserveScroll: true,
                onSuccess: () => {
                    showFormDialog.value = false;
                },
            },
        );
        return;
    }

    form.transform(() => payload).post(storeTournament().url, {
        preserveScroll: true,
        onSuccess: () => {
            showFormDialog.value = false;
        },
    });
}

function confirmDelete(): void {
    if (tournamentToDelete.value === null) {
        return;
    }

    deleting.value = true;
    router.delete(
        destroyTournament({ tournament: tournamentToDelete.value.id }).url,
        {
            preserveScroll: true,
            onFinish: () => {
                deleting.value = false;
                tournamentToDelete.value = null;
            },
        },
    );
}
</script>

<template>
    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <Head title="Tournaments" />

        <!-- Header -->
        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <div>
                <h1
                    class="text-2xl font-bold tracking-tight text-foreground"
                >
                    Tournaments
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Create 3x3 tournaments, register participating teams, and
                    schedule tournament games.
                </p>
            </div>
            <Button type="button" @click="openCreateDialog">
                <Plus class="size-4" />
                + Create Tournament
            </Button>
        </div>

        <!-- Empty State -->
        <div
            v-if="tournaments.length === 0"
            class="flex flex-col items-center justify-center rounded-xl border border-dashed border-border bg-card px-6 py-14 text-center"
        >
            <div
                class="flex size-12 items-center justify-center rounded-full bg-muted text-muted-foreground"
            >
                <Trophy class="size-6" />
            </div>
            <h2 class="mt-4 text-base font-semibold text-foreground">
                No tournaments yet
            </h2>
            <p class="mt-1 max-w-md text-sm text-muted-foreground">
                Create a tournament to organize team registrations and track
                multi-match competitions.
            </p>
            <Button type="button" class="mt-5" @click="openCreateDialog">
                <Plus class="size-4" />
                + Create Tournament
            </Button>
        </div>

        <!-- Tournaments Grid -->
        <div
            v-else
            class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3"
        >
            <div
                v-for="tournament in tournaments"
                :key="tournament.id"
                class="flex flex-col justify-between gap-4 rounded-xl border border-border bg-card p-5"
            >
                <div class="flex flex-col gap-2">
                    <div class="flex items-start justify-between gap-2">
                        <Link
                            :href="tournamentShow({ tournament: tournament.id })"
                            class="text-base font-semibold text-foreground hover:underline"
                        >
                            {{ tournament.name }}
                        </Link>
                        <Badge variant="outline" class="shrink-0 text-[11px]">
                            {{ tournament.status }}
                        </Badge>
                    </div>

                    <p
                        v-if="tournament.description"
                        class="line-clamp-2 text-xs text-muted-foreground"
                    >
                        {{ tournament.description }}
                    </p>

                    <div
                        class="mt-1 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted-foreground"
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
                                [tournament.venue, tournament.city]
                                    .filter(Boolean)
                                    .join(', ')
                            }}
                        </span>
                    </div>

                    <div class="mt-2 flex items-center gap-2 text-xs">
                        <Badge variant="secondary">
                            {{ tournament.teamsCount }} teams
                        </Badge>
                        <Badge variant="secondary">
                            {{ tournament.gamesCount }} games
                        </Badge>
                    </div>
                </div>

                <div
                    class="flex items-center justify-between gap-2 border-t border-border pt-3"
                >
                    <Button as-child variant="outline" size="sm">
                        <Link
                            :href="tournamentShow({ tournament: tournament.id })"
                        >
                            <Eye class="size-3.5" />
                            View Details
                        </Link>
                    </Button>

                    <div class="flex items-center gap-1">
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            @click="openEditDialog(tournament)"
                        >
                            <Edit2 class="size-3.5" />
                            Edit
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="text-destructive hover:text-destructive"
                            @click="tournamentToDelete = tournament"
                        >
                            <Trash2 class="size-3.5" />
                            Delete
                        </Button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Create / Edit Tournament Dialog -->
        <Dialog v-model:open="showFormDialog">
            <DialogContent class="max-w-lg">
                <DialogHeader>
                    <DialogTitle>
                        {{
                            editingTournament
                                ? 'Edit Tournament'
                                : 'Create Tournament'
                        }}
                    </DialogTitle>
                    <DialogDescription>
                        Configure tournament schedule, venue, and status.
                    </DialogDescription>
                </DialogHeader>

                <form
                    class="flex flex-col gap-3 py-2"
                    @submit.prevent="submitForm"
                >
                    <div>
                        <Label for="t-name">Tournament Name</Label>
                        <Input
                            id="t-name"
                            v-model="form.name"
                            required
                            placeholder="e.g., HoopLytic 3x3 Open"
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
                        <Label for="t-desc">Description</Label>
                        <Input
                            id="t-desc"
                            v-model="form.description"
                            placeholder="Optional overview..."
                            class="mt-1"
                        />
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <Label for="t-start">Start Date</Label>
                            <Input
                                id="t-start"
                                v-model="form.start_date"
                                type="date"
                                class="mt-1"
                            />
                        </div>
                        <div>
                            <Label for="t-end">End Date</Label>
                            <Input
                                id="t-end"
                                v-model="form.end_date"
                                type="date"
                                class="mt-1"
                            />
                            <p
                                v-if="form.errors.end_date"
                                class="mt-1 text-xs text-destructive"
                            >
                                {{ form.errors.end_date }}
                            </p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div>
                            <Label for="t-venue">Venue</Label>
                            <Input
                                id="t-venue"
                                v-model="form.venue"
                                placeholder="Arena"
                                class="mt-1"
                            />
                        </div>
                        <div>
                            <Label for="t-city">City</Label>
                            <Input
                                id="t-city"
                                v-model="form.city"
                                placeholder="Jakarta"
                                class="mt-1"
                            />
                        </div>
                        <div>
                            <Label for="t-status">Status</Label>
                            <select
                                id="t-status"
                                v-model="form.status"
                                class="mt-1 block h-9 w-full rounded-md border border-input bg-background px-3 text-sm text-foreground"
                            >
                                <option
                                    v-for="status in statuses"
                                    :key="status"
                                    :value="status"
                                >
                                    {{ status }}
                                </option>
                            </select>
                        </div>
                    </div>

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
                                    : editingTournament
                                      ? 'Update Tournament'
                                      : 'Create Tournament'
                            }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Delete Confirmation Dialog -->
        <Dialog
            :open="tournamentToDelete !== null"
            @update:open="(open) => { if (!open) tournamentToDelete = null; }"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        Delete {{ tournamentToDelete?.name }}?
                    </DialogTitle>
                    <DialogDescription>
                        This soft-deletes the tournament while preserving any
                        existing match snapshots.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="tournamentToDelete = null"
                    >
                        Cancel
                    </Button>
                    <Button
                        type="button"
                        variant="destructive"
                        :disabled="deleting"
                        @click="confirmDelete"
                    >
                        {{ deleting ? 'Deleting...' : 'Delete Tournament' }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
