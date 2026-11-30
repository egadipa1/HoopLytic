<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Edit2, Plus, Search, Shield, Trash2, Users } from '@lucide/vue';
import { ref } from 'vue';
import {
    destroy as destroyTeam,
    store as storeTeam,
    update as updateTeam,
} from '@/actions/App/Http/Controllers/BasketballTeamController';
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
import { index as basketballTeamsIndex } from '@/routes/basketball-teams';
import { index as playersIndex } from '@/routes/players';
import type { Team } from '@/types';

interface BasketballTeamItem {
    id: number;
    name: string;
    shortName: string | null;
    primaryColor: string;
    secondaryColor: string | null;
    logo: string | null;
    playersCount: number;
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
                title: 'Teams',
                href: props.currentTeam
                    ? basketballTeamsIndex(props.currentTeam.slug).url
                    : '#',
            },
        ],
    }),
});

const props = defineProps<{
    teams: BasketballTeamItem[];
    filters: {
        search: string;
    };
}>();

const search = ref(props.filters.search);
const showFormDialog = ref(false);
const editingTeam = ref<BasketballTeamItem | null>(null);
const teamToDelete = ref<BasketballTeamItem | null>(null);
const deleting = ref(false);

const teamForm = useForm({
    name: '',
    short_name: '',
    primary_color: '#1E40AF',
    secondary_color: '#FFFFFF',
    logo: '',
});

function applySearch(): void {
    router.get(
        basketballTeamsIndex().url,
        search.value.trim() ? { search: search.value.trim() } : {},
        { preserveState: true, replace: true },
    );
}

function openCreateDialog(): void {
    editingTeam.value = null;
    teamForm.reset();
    teamForm.clearErrors();
    teamForm.primary_color = '#1E40AF';
    teamForm.secondary_color = '#FFFFFF';
    showFormDialog.value = true;
}

function openEditDialog(team: BasketballTeamItem): void {
    editingTeam.value = team;
    teamForm.clearErrors();
    teamForm.name = team.name;
    teamForm.short_name = team.shortName ?? '';
    teamForm.primary_color = team.primaryColor || '#1E40AF';
    teamForm.secondary_color = team.secondaryColor ?? '';
    teamForm.logo = team.logo ?? '';
    showFormDialog.value = true;
}

function submitForm(): void {
    const payload = {
        name: teamForm.name,
        short_name: teamForm.short_name.trim() || null,
        primary_color: teamForm.primary_color,
        secondary_color: teamForm.secondary_color.trim() || null,
        logo: teamForm.logo.trim() || null,
    };

    if (editingTeam.value !== null) {
        teamForm.transform(() => payload).patch(
            updateTeam({ basketballTeam: editingTeam.value.id }).url,
            {
                preserveScroll: true,
                onSuccess: () => {
                    showFormDialog.value = false;
                },
            },
        );
        return;
    }

    teamForm.transform(() => payload).post(storeTeam().url, {
        preserveScroll: true,
        onSuccess: () => {
            showFormDialog.value = false;
        },
    });
}

function confirmDelete(): void {
    if (teamToDelete.value === null) {
        return;
    }

    deleting.value = true;
    router.delete(
        destroyTeam({ basketballTeam: teamToDelete.value.id }).url,
        {
            preserveScroll: true,
            onFinish: () => {
                deleting.value = false;
                teamToDelete.value = null;
            },
        },
    );
}
</script>

<template>
    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <Head title="Basketball Teams" />

        <!-- Header -->
        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <div>
                <h1
                    class="text-2xl font-bold tracking-tight text-foreground"
                >
                    Regular Basketball Teams
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Saved teams available for Regular 3x3 games in this
                    workspace. Tournament-only teams are managed inside each
                    Tournament.
                </p>
            </div>
            <Button type="button" @click="openCreateDialog">
                <Plus class="size-4" />
                + Add Team
            </Button>
        </div>

        <!-- Search Filter -->
        <form
            class="flex max-w-sm items-center gap-2"
            @submit.prevent="applySearch"
        >
            <div class="relative flex-1">
                <Search
                    class="absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                />
                <Input
                    v-model="search"
                    placeholder="Search teams..."
                    class="pl-8"
                />
            </div>
            <Button type="submit" variant="outline">Filter</Button>
        </form>

        <!-- Empty State -->
        <div
            v-if="teams.length === 0"
            class="flex flex-col items-center justify-center rounded-xl border border-dashed border-border bg-card px-6 py-14 text-center"
        >
            <div
                class="flex size-12 items-center justify-center rounded-full bg-muted text-muted-foreground"
            >
                <Shield class="size-6" />
            </div>
            <h2 class="mt-4 text-base font-semibold text-foreground">
                No basketball teams yet
            </h2>
            <p class="mt-1 max-w-md text-sm text-muted-foreground">
                Create your first basketball team to register players, enter
                tournaments, and set up 3x3 games.
            </p>
            <Button type="button" class="mt-5" @click="openCreateDialog">
                <Plus class="size-4" />
                + Add Team
            </Button>
        </div>

        <!-- Teams Grid -->
        <div
            v-else
            class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3"
        >
            <div
                v-for="team in teams"
                :key="team.id"
                class="flex flex-col justify-between gap-4 rounded-xl border border-border bg-card p-5"
            >
                <div class="flex items-start justify-between gap-3">
                    <div class="flex min-w-0 items-center gap-3">
                        <div
                            class="flex size-11 shrink-0 items-center justify-center rounded-lg border border-black/10 text-xs font-bold text-white"
                            :style="{ backgroundColor: team.primaryColor }"
                        >
                            {{
                                team.shortName ||
                                team.name.slice(0, 3).toUpperCase()
                            }}
                        </div>
                        <div class="min-w-0">
                            <h3
                                class="truncate text-base font-semibold text-foreground"
                            >
                                {{ team.name }}
                            </h3>
                            <div
                                class="mt-1 flex items-center gap-2 text-xs text-muted-foreground"
                            >
                                <Badge variant="outline" class="text-[11px]">
                                    <Users class="mr-1 size-3" />
                                    {{ team.playersCount }} players
                                </Badge>
                                <span
                                    v-if="team.secondaryColor"
                                    class="inline-flex items-center gap-1"
                                >
                                    <span
                                        class="size-3 rounded-full border border-border"
                                        :style="{
                                            backgroundColor:
                                                team.secondaryColor,
                                        }"
                                    />
                                    Secondary
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <div
                    class="flex items-center justify-between gap-2 border-t border-border pt-3"
                >
                    <Link
                        :href="
                            playersIndex(
                                {},
                                { query: { basketball_team_id: team.id } },
                            )
                        "
                        class="text-xs font-medium text-primary hover:underline"
                    >
                        View Roster →
                    </Link>

                    <div class="flex items-center gap-1">
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            @click="openEditDialog(team)"
                        >
                            <Edit2 class="size-3.5" />
                            Edit
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="text-destructive hover:text-destructive"
                            @click="teamToDelete = team"
                        >
                            <Trash2 class="size-3.5" />
                            Delete
                        </Button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Add / Edit Team Dialog -->
        <Dialog v-model:open="showFormDialog">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {{ editingTeam ? 'Edit Basketball Team' : 'Add Basketball Team' }}
                    </DialogTitle>
                    <DialogDescription>
                        Configure team identity, short name (max 5 chars), and
                        team colors.
                    </DialogDescription>
                </DialogHeader>

                <form class="flex flex-col gap-4 py-2" @submit.prevent="submitForm">
                    <div>
                        <Label for="team-name">Team Name</Label>
                        <Input
                            id="team-name"
                            v-model="teamForm.name"
                            required
                            placeholder="e.g., Jakarta Hoops"
                            class="mt-1"
                        />
                        <p
                            v-if="teamForm.errors.name"
                            class="mt-1 text-xs text-destructive"
                        >
                            {{ teamForm.errors.name }}
                        </p>
                    </div>

                    <div>
                        <Label for="team-logo">Logo URL (Optional)</Label>
                        <Input
                            id="team-logo"
                            v-model="teamForm.logo"
                            placeholder="Logo URL"
                            class="mt-1"
                        />
                        <p
                            v-if="teamForm.errors.logo"
                            class="mt-1 text-xs text-destructive"
                        >
                            {{ teamForm.errors.logo }}
                        </p>
                    </div>

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div>
                            <Label for="team-short">Short Name (Max 5)</Label>
                            <Input
                                id="team-short"
                                v-model="teamForm.short_name"
                                maxlength="5"
                                placeholder="JKT"
                                class="mt-1 uppercase"
                            />
                            <p
                                v-if="teamForm.errors.short_name"
                                class="mt-1 text-xs text-destructive"
                            >
                                {{ teamForm.errors.short_name }}
                            </p>
                        </div>

                        <div>
                            <Label for="team-primary">Primary Color</Label>
                            <div class="mt-1 flex items-center gap-2">
                                <input
                                    id="team-primary"
                                    v-model="teamForm.primary_color"
                                    type="color"
                                    class="h-9 w-12 cursor-pointer rounded border border-input bg-background p-0.5"
                                />
                                <Input
                                    v-model="teamForm.primary_color"
                                    class="font-mono text-xs uppercase"
                                />
                            </div>
                            <p
                                v-if="teamForm.errors.primary_color"
                                class="mt-1 text-xs text-destructive"
                            >
                                {{ teamForm.errors.primary_color }}
                            </p>
                        </div>

                        <div>
                            <Label for="team-secondary">Secondary Color</Label>
                            <div class="mt-1 flex items-center gap-2">
                                <input
                                    id="team-secondary"
                                    v-model="teamForm.secondary_color"
                                    type="color"
                                    class="h-9 w-12 cursor-pointer rounded border border-input bg-background p-0.5"
                                />
                                <Input
                                    v-model="teamForm.secondary_color"
                                    placeholder="#FFFFFF"
                                    class="font-mono text-xs uppercase"
                                />
                            </div>
                            <p
                                v-if="teamForm.errors.secondary_color"
                                class="mt-1 text-xs text-destructive"
                            >
                                {{ teamForm.errors.secondary_color }}
                            </p>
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
                        <Button type="submit" :disabled="teamForm.processing">
                            {{
                                teamForm.processing
                                    ? 'Saving...'
                                    : editingTeam
                                      ? 'Update Team'
                                      : 'Create Team'
                            }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Delete Confirmation Dialog -->
        <Dialog
            :open="teamToDelete !== null"
            @update:open="(open) => { if (!open) teamToDelete = null; }"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Delete {{ teamToDelete?.name }}?</DialogTitle>
                    <DialogDescription>
                        This removes the team from active master records while
                        preserving all historical match snapshots.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="teamToDelete = null"
                    >
                        Cancel
                    </Button>
                    <Button
                        type="button"
                        variant="destructive"
                        :disabled="deleting"
                        @click="confirmDelete"
                    >
                        {{ deleting ? 'Deleting...' : 'Delete Team' }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
