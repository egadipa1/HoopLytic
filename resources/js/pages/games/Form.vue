<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Plus, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import {
    store as storeGame,
    update as updateGame,
} from '@/actions/App/Http/Controllers/GameController';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dashboard } from '@/routes';
import { index as gamesIndex } from '@/routes/games';
import type { Team } from '@/types';

interface MasterPlayer {
    id: number;
    name: string;
    jerseyNumber: string;
    position: string | null;
    isCaptain: boolean;
}

interface MasterTeam {
    id: number;
    name: string;
    shortName: string | null;
    primaryColor: string;
    secondaryColor: string | null;
    players: MasterPlayer[];
}

interface TournamentOption {
    id: number;
    name: string;
    venue: string | null;
    city: string | null;
    country: string | null;
    participants: MasterTeam[];
}

interface OfficialOption {
    id: number;
    name: string;
}

interface SidePlayerForm {
    player_id: number | null;
    player_name_snapshot: string;
    jersey_number_snapshot: string;
    position_snapshot: string;
    is_captain: boolean;
    is_starter: boolean;
}

interface SideTeamForm {
    sourceType: 'SAVED' | 'TEMP';
    basketball_team_id: number | null;
    team_name_snapshot: string;
    short_name_snapshot: string;
    team_color_snapshot: string;
    secondary_color_snapshot: string;
    coach_name_snapshot: string;
    players: SidePlayerForm[];
}

interface OfficialFormRow {
    official_id: number | null;
    role: string;
    name_snapshot: string;
}

const props = defineProps<{
    masterTeams: MasterTeam[];
    tournaments: TournamentOption[];
    masterOfficials: OfficialOption[];
    preselectedTournamentId: number | null;
    game: {
        id: number;
        gameMode: 'REGULAR' | 'TOURNAMENT';
        status: 'DRAFT' | 'READY';
        tournamentId: number | null;
        gameNumber: string | null;
        competitionName: string | null;
        scheduledAt: string | null;
        venue: string | null;
        city: string | null;
        court: string | null;
        country: string | null;
        periodsCount: number;
        periodDurationSeconds: number;
        targetScore: number;
        overtimeTargetPoints: number;
        timeoutLimit: number;
        initialPossessionSide: 'A' | 'B' | null;
        teams: {
            A: {
                basketballTeamId: number | null;
                teamName: string;
                shortName: string | null;
                primaryColor: string;
                secondaryColor: string | null;
                coachName: string | null;
                players: Array<{
                    playerId: number | null;
                    name: string;
                    jerseyNumber: string;
                    position: string | null;
                    isCaptain: boolean;
                    isStarter: boolean;
                }>;
            } | null;
            B: {
                basketballTeamId: number | null;
                teamName: string;
                shortName: string | null;
                primaryColor: string;
                secondaryColor: string | null;
                coachName: string | null;
                players: Array<{
                    playerId: number | null;
                    name: string;
                    jerseyNumber: string;
                    position: string | null;
                    isCaptain: boolean;
                    isStarter: boolean;
                }>;
            } | null;
        };
        officials: Array<{
            official_id: number | null;
            role: string;
            name_snapshot: string;
        }>;
    } | null;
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
                title: 'Games',
                href: props.currentTeam
                    ? gamesIndex(props.currentTeam.slug).url
                    : '#',
            },
            { title: 'Game Setup', href: '#' },
        ],
    }),
});

function buildInitialSide(side: 'A' | 'B'): SideTeamForm {
    const existing = props.game?.teams[side];
    if (existing) {
        return {
            sourceType: existing.basketballTeamId !== null ? 'SAVED' : 'TEMP',
            basketball_team_id: existing.basketballTeamId,
            team_name_snapshot: existing.teamName,
            short_name_snapshot: existing.shortName ?? '',
            team_color_snapshot: existing.primaryColor || '#1E40AF',
            secondary_color_snapshot: existing.secondaryColor ?? '',
            coach_name_snapshot: existing.coachName ?? '',
            players: existing.players.map((p) => ({
                player_id: p.playerId,
                player_name_snapshot: p.name,
                jersey_number_snapshot: p.jerseyNumber,
                position_snapshot: p.position ?? '',
                is_captain: p.isCaptain,
                is_starter: p.isStarter,
            })),
        };
    }

    return {
        sourceType: props.masterTeams.length > 0 ? 'SAVED' : 'TEMP',
        basketball_team_id: null,
        team_name_snapshot: '',
        short_name_snapshot: '',
        team_color_snapshot: side === 'A' ? '#1E40AF' : '#DC2626',
        secondary_color_snapshot: '',
        coach_name_snapshot: '',
        players: [],
    };
}

const isEditMode = computed(() => props.game !== null);

const gameMode = ref<'REGULAR' | 'TOURNAMENT'>(
    props.game?.gameMode ??
        (props.preselectedTournamentId ? 'TOURNAMENT' : 'REGULAR'),
);

const tournamentId = ref<number | null>(
    props.game?.tournamentId ?? props.preselectedTournamentId ?? null,
);

const sideA = ref<SideTeamForm>(buildInitialSide('A'));
const sideB = ref<SideTeamForm>(buildInitialSide('B'));

const officials = ref<OfficialFormRow[]>(
    props.game?.officials.map((o) => ({
        official_id: o.official_id,
        role: o.role,
        name_snapshot: o.name_snapshot,
    })) ?? [],
);

const form = useForm({
    game_mode: gameMode.value,
    tournament_id: tournamentId.value,
    status: props.game?.status ?? ('READY' as 'DRAFT' | 'READY'),
    game_number: props.game?.gameNumber ?? '',
    competition_name: props.game?.competitionName ?? '',
    scheduled_at: props.game?.scheduledAt ?? '',
    venue: props.game?.venue ?? '',
    city: props.game?.city ?? '',
    court: props.game?.court ?? '',
    periods_count: props.game?.periodsCount ?? 1,
    period_duration_seconds: props.game?.periodDurationSeconds ?? 600,
    target_score: props.game?.targetScore ?? 21,
    overtime_target_points: props.game?.overtimeTargetPoints ?? 2,
    initial_possession_side: props.game?.initialPossessionSide ?? null,
});

const selectedTournament = computed<TournamentOption | null>(
    () =>
        props.tournaments.find((t) => t.id === tournamentId.value) ?? null,
);

const availableTeamsForMode = computed<MasterTeam[]>(() => {
    if (gameMode.value === 'TOURNAMENT') {
        return selectedTournament.value?.participants ?? [];
    }

    return props.masterTeams;
});

function getSideRef(side: 'A' | 'B'): SideTeamForm {
    return side === 'A' ? sideA.value : sideB.value;
}

function handleModeChange(mode: 'REGULAR' | 'TOURNAMENT'): void {
    gameMode.value = mode;
    if (mode === 'TOURNAMENT') {
        sideA.value.sourceType = 'SAVED';
        sideB.value.sourceType = 'SAVED';
        if (tournamentId.value === null && props.tournaments.length > 0) {
            tournamentId.value = props.tournaments[0].id;
        }
    } else {
        tournamentId.value = null;
    }
}

function handleSavedTeamSelect(side: 'A' | 'B', teamId: number | null): void {
    const target = getSideRef(side);
    target.basketball_team_id = teamId;

    const found = availableTeamsForMode.value.find((t) => t.id === teamId);
    if (!found) {
        target.players = [];
        return;
    }

    target.team_name_snapshot = found.name;
    target.short_name_snapshot = found.shortName ?? '';
    target.team_color_snapshot = found.primaryColor || '#1E40AF';
    target.secondary_color_snapshot = found.secondaryColor ?? '';
    target.players = found.players.map((p, idx) => ({
        player_id: p.id,
        player_name_snapshot: p.name,
        jersey_number_snapshot: p.jerseyNumber,
        position_snapshot: p.position ?? '',
        is_captain: p.isCaptain,
        is_starter: idx < 3,
    }));
}

function toggleMasterPlayer(side: 'A' | 'B', player: MasterPlayer): void {
    const target = getSideRef(side);
    const existingIdx = target.players.findIndex(
        (p) => p.player_id === player.id,
    );

    if (existingIdx >= 0) {
        target.players.splice(existingIdx, 1);
        return;
    }

    target.players.push({
        player_id: player.id,
        player_name_snapshot: player.name,
        jersey_number_snapshot: player.jerseyNumber,
        position_snapshot: player.position ?? '',
        is_captain: player.isCaptain,
        is_starter: target.players.length < 3,
    });
}

function addTempPlayer(side: 'A' | 'B'): void {
    const target = getSideRef(side);
    target.players.push({
        player_id: null,
        player_name_snapshot: '',
        jersey_number_snapshot: '',
        position_snapshot: '',
        is_captain: false,
        is_starter: target.players.length < 3,
    });
}

function removePlayerRow(side: 'A' | 'B', index: number): void {
    getSideRef(side).players.splice(index, 1);
}

function addOfficialRow(): void {
    officials.value.push({
        official_id: null,
        role: officials.value.length === 0 ? 'Crew Chief' : 'Umpire',
        name_snapshot: '',
    });
}

function handleMasterOfficialSelect(index: number, officialId: number | null): void {
    const row = officials.value[index];
    row.official_id = officialId;

    if (officialId !== null) {
        const found = props.masterOfficials.find((o) => o.id === officialId);
        if (found) {
            row.name_snapshot = found.name;
        }
    }
}

function serializeSide(side: 'A' | 'B', data: SideTeamForm): Record<string, unknown> {
    const useSaved =
        gameMode.value === 'TOURNAMENT' || data.sourceType === 'SAVED';

    return {
        side,
        basketball_team_id: useSaved ? data.basketball_team_id : null,
        team_name_snapshot: data.team_name_snapshot,
        short_name_snapshot: data.short_name_snapshot || null,
        team_color_snapshot: data.team_color_snapshot,
        secondary_color_snapshot: data.secondary_color_snapshot || null,
        coach_name_snapshot: data.coach_name_snapshot || null,
        players: data.players.map((p) => ({
            player_id: useSaved ? p.player_id : null,
            player_name_snapshot: p.player_name_snapshot,
            jersey_number_snapshot: p.jersey_number_snapshot,
            position_snapshot: p.position_snapshot || null,
            is_captain: p.is_captain,
            is_starter: p.is_starter,
        })),
    };
}

function submitForm(): void {
    const payload = {
        game_mode: gameMode.value,
        tournament_id:
            gameMode.value === 'TOURNAMENT' ? tournamentId.value : null,
        status: form.status,
        game_number: form.game_number || null,
        competition_name: form.competition_name || null,
        scheduled_at: form.scheduled_at || null,
        venue: form.venue || null,
        city: form.city || null,
        court: form.court || null,
        periods_count: form.periods_count,
        period_duration_seconds: form.period_duration_seconds,
        target_score: form.target_score,
        overtime_target_points: form.overtime_target_points,
        initial_possession_side: form.initial_possession_side,
        teams: {
            A: serializeSide('A', sideA.value),
            B: serializeSide('B', sideB.value),
        },
        officials: officials.value.filter(
            (o) => o.name_snapshot.trim() !== '' || o.official_id !== null,
        ),
    };

    if (isEditMode.value && props.game !== null) {
        form.transform(() => payload).patch(
            updateGame({ game: props.game.id }).url,
        );
        return;
    }

    form.transform(() => payload).post(storeGame().url);
}

const errorList = computed(() => Object.values(form.errors));
</script>

<template>
    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <Head :title="isEditMode ? 'Edit Game Setup' : 'Create Game'" />

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-foreground">
                    {{ isEditMode ? 'Edit Game Setup' : 'Create 3x3 Game' }}
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Configure Regular or Tournament game, team snapshots,
                    rosters, and officials.
                </p>
            </div>
            <Button as-child variant="outline">
                <Link :href="gamesIndex()">Back to Games</Link>
            </Button>
        </div>

        <!-- Validation Errors Summary -->
        <div
            v-if="errorList.length > 0"
            class="rounded-xl border border-destructive/40 bg-destructive/10 p-4 text-sm text-destructive"
        >
            <p class="font-semibold">Please fix the following errors:</p>
            <ul class="mt-1 list-disc pl-5 text-xs">
                <li v-for="(err, idx) in errorList" :key="idx">{{ err }}</li>
            </ul>
        </div>

        <form class="flex flex-col gap-6" @submit.prevent="submitForm">
            <!-- Step 1: Game Mode & Match Info -->
            <div class="rounded-xl border border-border bg-card p-5">
                <h2 class="text-base font-semibold text-foreground">
                    1. Match Mode & Information
                </h2>

                <div class="mt-4 flex flex-wrap gap-2">
                    <Button
                        type="button"
                        :variant="
                            gameMode === 'REGULAR' ? 'default' : 'outline'
                        "
                        @click="handleModeChange('REGULAR')"
                    >
                        Regular Game
                    </Button>
                    <Button
                        type="button"
                        :variant="
                            gameMode === 'TOURNAMENT' ? 'default' : 'outline'
                        "
                        @click="handleModeChange('TOURNAMENT')"
                    >
                        Tournament Game
                    </Button>
                </div>

                <div
                    v-if="gameMode === 'TOURNAMENT'"
                    class="mt-4 max-w-md"
                >
                    <Label for="tournament-select">Select Tournament</Label>
                    <select
                        id="tournament-select"
                        v-model="tournamentId"
                        class="mt-1 block h-9 w-full rounded-md border border-input bg-background px-3 text-sm text-foreground"
                    >
                        <option :value="null">-- Choose Tournament --</option>
                        <option
                            v-for="t in tournaments"
                            :key="t.id"
                            :value="t.id"
                        >
                            {{ t.name }} ({{ t.participants.length }} teams)
                        </option>
                    </select>
                </div>

                <div
                    class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4"
                >
                    <div>
                        <Label for="game-number">Game Number</Label>
                        <Input
                            id="game-number"
                            v-model="form.game_number"
                            placeholder="01"
                            class="mt-1"
                        />
                    </div>
                    <div>
                        <Label for="comp-name">Competition Name</Label>
                        <Input
                            id="comp-name"
                            v-model="form.competition_name"
                            placeholder="3x3 Weekend Series"
                            class="mt-1"
                        />
                    </div>
                    <div>
                        <Label for="scheduled-at">Scheduled Date/Time</Label>
                        <Input
                            id="scheduled-at"
                            v-model="form.scheduled_at"
                            type="datetime-local"
                            class="mt-1"
                        />
                    </div>
                    <div>
                        <Label for="setup-status">Setup Status</Label>
                        <select
                            id="setup-status"
                            v-model="form.status"
                            class="mt-1 block h-9 w-full rounded-md border border-input bg-background px-3 text-sm text-foreground"
                        >
                            <option value="READY">READY</option>
                            <option value="DRAFT">DRAFT</option>
                        </select>
                    </div>
                    <div>
                        <Label for="venue">Venue</Label>
                        <Input
                            id="venue"
                            v-model="form.venue"
                            placeholder="Main Arena"
                            class="mt-1"
                        />
                    </div>
                    <div>
                        <Label for="court">Court</Label>
                        <Input
                            id="court"
                            v-model="form.court"
                            placeholder="Court 1"
                            class="mt-1"
                        />
                    </div>
                    <div>
                        <Label for="duration">Period Duration (sec)</Label>
                        <Input
                            id="duration"
                            v-model.number="form.period_duration_seconds"
                            type="number"
                            min="60"
                            class="mt-1"
                        />
                    </div>
                    <div>
                        <Label for="target-score">Target Score</Label>
                        <Input
                            id="target-score"
                            v-model.number="form.target_score"
                            type="number"
                            min="1"
                            class="mt-1"
                        />
                    </div>
                </div>
            </div>

            <!-- Step 2: Teams & Rosters (Side A & Side B) -->
            <div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
                <div
                    v-for="sideKey in (['A', 'B'] as const)"
                    :key="sideKey"
                    class="flex flex-col gap-4 rounded-xl border border-border bg-card p-5"
                >
                    <div class="flex items-center justify-between">
                        <h2 class="text-base font-semibold text-foreground">
                            Team {{ sideKey }} Setup
                        </h2>
                        <div
                            v-if="gameMode === 'REGULAR'"
                            class="flex gap-1.5"
                        >
                            <Button
                                type="button"
                                size="sm"
                                :variant="
                                    getSideRef(sideKey).sourceType === 'SAVED'
                                        ? 'default'
                                        : 'outline'
                                "
                                @click="
                                    getSideRef(sideKey).sourceType = 'SAVED'
                                "
                            >
                                Saved Team
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                :variant="
                                    getSideRef(sideKey).sourceType === 'TEMP'
                                        ? 'default'
                                        : 'outline'
                                "
                                @click="
                                    () => {
                                        const s = getSideRef(sideKey);
                                        s.sourceType = 'TEMP';
                                        s.basketball_team_id = null;
                                        s.players = [];
                                    }
                                "
                            >
                                Temporary Team
                            </Button>
                        </div>
                    </div>

                    <!-- Saved Team Selector -->
                    <div
                        v-if="
                            gameMode === 'TOURNAMENT' ||
                            getSideRef(sideKey).sourceType === 'SAVED'
                        "
                    >
                        <Label>
                            {{
                                gameMode === 'TOURNAMENT'
                                    ? 'Select Tournament Participant'
                                    : 'Select Saved Basketball Team'
                            }}
                        </Label>
                        <select
                            :value="getSideRef(sideKey).basketball_team_id"
                            class="mt-1 block h-9 w-full rounded-md border border-input bg-background px-3 text-sm text-foreground"
                            @change="
                                (e) => {
                                    const val = (e.target as HTMLSelectElement)
                                        .value;
                                    handleSavedTeamSelect(
                                        sideKey,
                                        val ? Number(val) : null,
                                    );
                                }
                            "
                        >
                            <option value="">-- Select Team --</option>
                            <option
                                v-for="t in availableTeamsForMode"
                                :key="t.id"
                                :value="t.id"
                            >
                                {{ t.name }} ({{ t.players.length }} players)
                            </option>
                        </select>
                    </div>

                    <!-- Snapshot Team Identity -->
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div class="sm:col-span-2">
                            <Label>Team Name</Label>
                            <Input
                                v-model="getSideRef(sideKey).team_name_snapshot"
                                required
                                placeholder="Team Name"
                                class="mt-1"
                            />
                        </div>
                        <div>
                            <Label>Short (Max 5)</Label>
                            <Input
                                v-model="
                                    getSideRef(sideKey).short_name_snapshot
                                "
                                maxlength="5"
                                placeholder="TMA"
                                class="mt-1 uppercase"
                            />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div>
                            <Label>Primary Color</Label>
                            <div class="mt-1 flex items-center gap-2">
                                <input
                                    v-model="
                                        getSideRef(sideKey).team_color_snapshot
                                    "
                                    type="color"
                                    class="h-9 w-11 cursor-pointer rounded border border-input bg-background p-0.5"
                                />
                                <Input
                                    v-model="
                                        getSideRef(sideKey).team_color_snapshot
                                    "
                                    class="font-mono text-xs"
                                />
                            </div>
                        </div>
                        <div>
                            <Label>Coach (Optional)</Label>
                            <Input
                                v-model="
                                    getSideRef(sideKey).coach_name_snapshot
                                "
                                placeholder="Coach Name"
                                class="mt-1"
                            />
                        </div>
                    </div>

                    <!-- Roster Selection -->
                    <div class="border-t border-border pt-3">
                        <div class="mb-2 flex items-center justify-between">
                            <span
                                class="text-xs font-semibold text-muted-foreground uppercase"
                            >
                                Roster ({{ getSideRef(sideKey).players.length }})
                            </span>
                            <Button
                                v-if="
                                    gameMode === 'REGULAR' &&
                                    getSideRef(sideKey).sourceType === 'TEMP'
                                "
                                type="button"
                                size="sm"
                                variant="outline"
                                @click="addTempPlayer(sideKey)"
                            >
                                <Plus class="size-3.5" />
                                Add Temp Player
                            </Button>
                        </div>

                        <!-- Master Roster Checkboxes when Saved Team is selected -->
                        <div
                            v-if="
                                (gameMode === 'TOURNAMENT' ||
                                    getSideRef(sideKey).sourceType ===
                                        'SAVED') &&
                                getSideRef(sideKey).basketball_team_id !== null
                            "
                            class="flex flex-wrap gap-1.5"
                        >
                            <button
                                v-for="mp in availableTeamsForMode.find(
                                    (t) =>
                                        t.id ===
                                        getSideRef(sideKey).basketball_team_id,
                                )?.players ?? []"
                                :key="mp.id"
                                type="button"
                                class="rounded-md border px-2.5 py-1 text-xs font-medium transition-colors"
                                :class="
                                    getSideRef(sideKey).players.some(
                                        (p) => p.player_id === mp.id,
                                    )
                                        ? 'border-primary bg-primary text-primary-foreground'
                                        : 'border-border bg-background text-foreground hover:bg-muted'
                                "
                                @click="toggleMasterPlayer(sideKey, mp)"
                            >
                                #{{ mp.jerseyNumber }} {{ mp.name }}
                            </button>
                        </div>

                        <!-- Temp Players Rows -->
                        <div
                            v-else-if="
                                gameMode === 'REGULAR' &&
                                getSideRef(sideKey).sourceType === 'TEMP'
                            "
                            class="flex flex-col gap-2"
                        >
                            <div
                                v-for="(player, idx) in getSideRef(sideKey)
                                    .players"
                                :key="idx"
                                class="flex items-center gap-2"
                            >
                                <Input
                                    v-model="player.jersey_number_snapshot"
                                    placeholder="#"
                                    maxlength="4"
                                    class="w-16"
                                />
                                <Input
                                    v-model="player.player_name_snapshot"
                                    placeholder="Player Name"
                                    class="flex-1"
                                />
                                <Badge
                                    variant="outline"
                                    class="cursor-pointer text-[10px]"
                                    @click="
                                        player.is_starter = !player.is_starter
                                    "
                                >
                                    {{ player.is_starter ? 'Starter' : 'Bench' }}
                                </Badge>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    class="text-destructive"
                                    @click="removePlayerRow(sideKey, idx)"
                                >
                                    <Trash2 class="size-3.5" />
                                </Button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Step 3: Officials -->
            <div class="rounded-xl border border-border bg-card p-5">
                <div class="flex items-center justify-between">
                    <div>
                        <h2 class="text-base font-semibold text-foreground">
                            3. Match Officials
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            Assign Crew Chief, Umpire, or Referee (optional).
                        </p>
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="addOfficialRow"
                    >
                        <Plus class="size-3.5" />
                        Add Official
                    </Button>
                </div>

                <div
                    v-if="officials.length > 0"
                    class="mt-4 flex flex-col gap-2.5"
                >
                    <div
                        v-for="(row, idx) in officials"
                        :key="idx"
                        class="grid grid-cols-1 items-center gap-2 sm:grid-cols-12"
                    >
                        <select
                            v-model="row.role"
                            class="h-9 rounded-md border border-input bg-background px-3 text-sm sm:col-span-3"
                        >
                            <option value="Crew Chief">Crew Chief</option>
                            <option value="Umpire">Umpire</option>
                            <option value="Referee">Referee</option>
                            <option value="Game Commissioner">
                                Game Commissioner
                            </option>
                            <option value="Chair">Chair</option>
                        </select>

                        <select
                            v-if="masterOfficials.length > 0"
                            :value="row.official_id ?? ''"
                            class="h-9 rounded-md border border-input bg-background px-3 text-sm sm:col-span-4"
                            @change="
                                (e) => {
                                    const val = (e.target as HTMLSelectElement)
                                        .value;
                                    handleMasterOfficialSelect(
                                        idx,
                                        val ? Number(val) : null,
                                    );
                                }
                            "
                        >
                            <option value="">Custom Name</option>
                            <option
                                v-for="mo in masterOfficials"
                                :key="mo.id"
                                :value="mo.id"
                            >
                                {{ mo.name }}
                            </option>
                        </select>

                        <Input
                            v-model="row.name_snapshot"
                            placeholder="Official Name"
                            class="sm:col-span-4"
                        />

                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="text-destructive sm:col-span-1"
                            @click="officials.splice(idx, 1)"
                        >
                            <Trash2 class="size-3.5" />
                        </Button>
                    </div>
                </div>
            </div>

            <!-- Submit -->
            <div class="flex items-center justify-end gap-3">
                <Button as-child variant="outline">
                    <Link :href="gamesIndex()">Cancel</Link>
                </Button>
                <Button type="submit" :disabled="form.processing">
                    {{
                        form.processing
                            ? 'Saving...'
                            : isEditMode
                              ? 'Update Game Setup'
                              : 'Create Game'
                    }}
                </Button>
            </div>
        </form>
    </div>
</template>
