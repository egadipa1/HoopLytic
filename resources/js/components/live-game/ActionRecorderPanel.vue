<script setup lang="ts">
import {
    AlertOctagon,
    ArrowLeftRight,
    Check,
    RotateCcw,
    Target,
    X,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type {
    LiveGameEventPayload,
    LiveGamePlay,
    LiveGamePlayer,
    LiveGameTeam,
    PrimaryActionType,
} from '@/types';

const SUBTYPES: Record<PrimaryActionType, string[]> = {
    MADE: [
        'Jump Shot',
        'Layup',
        'Dunk',
        'Hook Shot',
        'Other Shot',
        'Free Throw Made',
    ],
    MISSED: [
        'Jump Shot',
        'Layup',
        'Dunk',
        'Hook Shot',
        'Other Shot',
        'Free Throw Missed',
    ],
    FOUL: [
        'Personal Foul',
        'Offensive Foul',
        'Technical Foul',
        'Unsportsmanlike Foul',
        'Other Foul',
    ],
    TURNOVER: [
        'Bad Pass',
        'Traveling',
        'Double Dribble',
        'Out of Bounds',
        'Offensive Foul',
        'Shot Clock Violation',
        'Other Turnover',
    ],
};

const props = defineProps<{
    teamA: LiveGameTeam | null;
    teamB: LiveGameTeam | null;
    selectedPlayer: LiveGamePlayer | null;
    courtX: number | null;
    courtY: number | null;
    editingPlay: LiveGamePlay | null;
    canRecord: boolean;
    processing: boolean;
}>();

const emit = defineEmits<{
    (e: 'action-type-changed', action: PrimaryActionType | null): void;
    (e: 'select-player-id', playerId: number | null): void;
    (e: 'set-coordinates', coords: { x: number | null; y: number | null }): void;
    (
        e: 'submit-play',
        payload: {
            events: LiveGameEventPayload[];
            correction_reason?: string | null;
        },
    ): void;
    (e: 'cancel-edit'): void;
}>();

const primaryAction = ref<PrimaryActionType | null>(null);
const subtype = ref<string>('');
const shotValue = ref<1 | 2>(1);
const foulTeamId = ref<number | null>(null);
const assistPlayerId = ref<number | null>(null);
const reboundPlayerId = ref<number | null>(null);
const stealPlayerId = ref<number | null>(null);
const foulDrawnPlayerId = ref<number | null>(null);
const freeThrowCount = ref<0 | 1 | 2>(0);
const freeThrowResults = ref<['MADE' | 'MISSED', 'MADE' | 'MISSED']>([
    'MADE',
    'MADE',
]);
const correctionReason = ref<string>('');

const allTeams = computed(() =>
    [props.teamA, props.teamB].filter((t): t is LiveGameTeam => t !== null),
);

const actorTeam = computed<LiveGameTeam | null>(() => {
    if (props.selectedPlayer !== null) {
        return (
            allTeams.value.find(
                (t) => t.id === props.selectedPlayer?.gameTeamId,
            ) ?? null
        );
    }

    if (primaryAction.value === 'FOUL' && foulTeamId.value !== null) {
        return (
            allTeams.value.find((t) => t.id === foulTeamId.value) ?? null
        );
    }

    return null;
});

const opponentTeam = computed<LiveGameTeam | null>(() => {
    if (actorTeam.value === null) {
        return null;
    }

    return allTeams.value.find((t) => t.id !== actorTeam.value?.id) ?? null;
});

const teammates = computed<LiveGamePlayer[]>(() => {
    if (actorTeam.value === null) {
        return [];
    }

    return actorTeam.value.players.filter(
        (p) => p.id !== props.selectedPlayer?.id,
    );
});

const opponentPlayers = computed<LiveGamePlayer[]>(
    () => opponentTeam.value?.players ?? [],
);

const allPlayers = computed<LiveGamePlayer[]>(() =>
    allTeams.value.flatMap((t) => t.players),
);

const isFreeThrowPrimary = computed(
    () =>
        subtype.value === 'Free Throw Made' ||
        subtype.value === 'Free Throw Missed',
);

const needsShotDetails = computed(
    () =>
        (primaryAction.value === 'MADE' || primaryAction.value === 'MISSED') &&
        !isFreeThrowPrimary.value,
);

const reboundTypeLabel = computed(() => {
    if (reboundPlayerId.value === null || actorTeam.value === null) {
        return null;
    }

    const rebounder = allPlayers.value.find(
        (p) => p.id === reboundPlayerId.value,
    );

    if (!rebounder) {
        return null;
    }

    return rebounder.gameTeamId === actorTeam.value.id
        ? 'Offensive Rebound'
        : 'Defensive Rebound';
});

const canSubmit = computed(() => {
    if (!props.canRecord || props.processing || primaryAction.value === null) {
        return false;
    }

    if (subtype.value === '') {
        return false;
    }

    if (primaryAction.value === 'FOUL') {
        return (
            props.selectedPlayer !== null || foulTeamId.value !== null
        );
    }

    return props.selectedPlayer !== null;
});

watch(primaryAction, (next) => {
    emit('action-type-changed', next);

    if (next === null) {
        subtype.value = '';
        return;
    }

    if (!SUBTYPES[next].includes(subtype.value)) {
        subtype.value = SUBTYPES[next][0];
    }

    if (next === 'FOUL' && foulTeamId.value === null && props.teamA !== null) {
        foulTeamId.value =
            props.selectedPlayer?.gameTeamId ?? props.teamA.id;
    }
});

watch(
    () => props.selectedPlayer,
    (player) => {
        if (player !== null) {
            foulTeamId.value = player.gameTeamId;
            if (assistPlayerId.value === player.id) {
                assistPlayerId.value = null;
            }
        }
    },
);

watch(
    () => props.editingPlay,
    (play) => {
        if (play === null) {
            resetForm();
            return;
        }

        const activeEvents = play.events.filter((e) => e.voidedAt === null);
        const primary = activeEvents.find((e) => e.eventRole === 'PRIMARY');

        if (!primary || !primary.eventType) {
            return;
        }

        emit('select-player-id', primary.gamePlayerId);
        primaryAction.value = primary.eventType;
        subtype.value =
            primary.eventSubtype ?? SUBTYPES[primary.eventType][0];
        shotValue.value = primary.shotValue === 2 ? 2 : 1;
        foulTeamId.value = primary.gameTeamId;
        emit('set-coordinates', {
            x: primary.courtX,
            y: primary.courtY,
        });

        const assist = activeEvents.find((e) => e.eventRole === 'ASSIST');
        assistPlayerId.value = assist?.gamePlayerId ?? null;

        const rebound = activeEvents.find((e) => e.eventRole === 'REBOUND');
        reboundPlayerId.value = rebound?.gamePlayerId ?? null;

        const steal = activeEvents.find((e) => e.eventRole === 'STEAL');
        stealPlayerId.value = steal?.gamePlayerId ?? null;

        const foulDrawn = activeEvents.find(
            (e) => e.eventRole === 'FOUL_DRAWN',
        );
        foulDrawnPlayerId.value = foulDrawn?.gamePlayerId ?? null;

        const fts = activeEvents.filter((e) => e.eventRole === 'FREE_THROW');
        freeThrowCount.value = Math.min(2, fts.length) as 0 | 1 | 2;
        freeThrowResults.value = [
            fts[0]?.result === 'MISSED' ? 'MISSED' : 'MADE',
            fts[1]?.result === 'MISSED' ? 'MISSED' : 'MADE',
        ];
        correctionReason.value = play.correctionReason ?? '';
    },
);

function selectPrimaryAction(action: PrimaryActionType): void {
    if (!props.canRecord) {
        return;
    }

    primaryAction.value = action;
    assistPlayerId.value = null;
    reboundPlayerId.value = null;
    stealPlayerId.value = null;
    foulDrawnPlayerId.value = null;
    freeThrowCount.value = 0;
}

function resetForm(): void {
    primaryAction.value = null;
    subtype.value = '';
    shotValue.value = 1;
    assistPlayerId.value = null;
    reboundPlayerId.value = null;
    stealPlayerId.value = null;
    foulDrawnPlayerId.value = null;
    freeThrowCount.value = 0;
    freeThrowResults.value = ['MADE', 'MADE'];
    correctionReason.value = '';
    emit('set-coordinates', { x: null, y: null });
}

function handleSubmit(): void {
    if (!canSubmit.value || primaryAction.value === null) {
        return;
    }

    const teamId = actorTeam.value?.id ?? null;
    const playerId = props.selectedPlayer?.id ?? null;
    const events: LiveGameEventPayload[] = [];

    if (primaryAction.value === 'MADE') {
        const isFt = subtype.value === 'Free Throw Made';
        const points = isFt ? 1 : shotValue.value;

        events.push({
            event_role: 'PRIMARY',
            event_type: 'MADE',
            event_subtype: subtype.value,
            game_team_id: teamId,
            game_player_id: playerId,
            shot_value: isFt ? 1 : shotValue.value,
            points_awarded: points,
            result: 'MADE',
            court_x: isFt ? null : props.courtX,
            court_y: isFt ? null : props.courtY,
        });

        if (!isFt && assistPlayerId.value !== null && teamId !== null) {
            events.push({
                event_role: 'ASSIST',
                event_type: null,
                event_subtype: 'Assist',
                game_team_id: teamId,
                game_player_id: assistPlayerId.value,
                related_game_player_id: playerId,
            });
        }
    } else if (primaryAction.value === 'MISSED') {
        const isFt = subtype.value === 'Free Throw Missed';

        events.push({
            event_role: 'PRIMARY',
            event_type: 'MISSED',
            event_subtype: subtype.value,
            game_team_id: teamId,
            game_player_id: playerId,
            shot_value: isFt ? 1 : shotValue.value,
            points_awarded: 0,
            result: 'MISSED',
            court_x: isFt ? null : props.courtX,
            court_y: isFt ? null : props.courtY,
        });

        if (reboundPlayerId.value !== null) {
            const rebounder = allPlayers.value.find(
                (p) => p.id === reboundPlayerId.value,
            );
            if (rebounder) {
                const isOffensive = rebounder.gameTeamId === teamId;
                events.push({
                    event_role: 'REBOUND',
                    event_type: null,
                    event_subtype: isOffensive
                        ? 'Offensive Rebound'
                        : 'Defensive Rebound',
                    game_team_id: rebounder.gameTeamId,
                    game_player_id: rebounder.id,
                    related_game_player_id: playerId,
                });
            }
        }
    } else if (primaryAction.value === 'FOUL') {
        events.push({
            event_role: 'PRIMARY',
            event_type: 'FOUL',
            event_subtype: subtype.value,
            game_team_id: teamId,
            game_player_id: playerId,
            related_game_player_id: foulDrawnPlayerId.value,
        });

        if (foulDrawnPlayerId.value !== null && opponentTeam.value !== null) {
            events.push({
                event_role: 'FOUL_DRAWN',
                event_type: null,
                event_subtype: 'Foul Drawn',
                game_team_id: opponentTeam.value.id,
                game_player_id: foulDrawnPlayerId.value,
                related_game_player_id: playerId,
            });

            for (let i = 0; i < freeThrowCount.value; i++) {
                const ftResult = freeThrowResults.value[i];
                events.push({
                    event_role: 'FREE_THROW',
                    event_type: null,
                    event_subtype:
                        ftResult === 'MADE'
                            ? 'Free Throw Made'
                            : 'Free Throw Missed',
                    game_team_id: opponentTeam.value.id,
                    game_player_id: foulDrawnPlayerId.value,
                    shot_value: 1,
                    points_awarded: ftResult === 'MADE' ? 1 : 0,
                    result: ftResult,
                });
            }
        }
    } else if (primaryAction.value === 'TURNOVER') {
        events.push({
            event_role: 'PRIMARY',
            event_type: 'TURNOVER',
            event_subtype: subtype.value,
            game_team_id: teamId,
            game_player_id: playerId,
            related_game_player_id: stealPlayerId.value,
        });

        if (stealPlayerId.value !== null && opponentTeam.value !== null) {
            events.push({
                event_role: 'STEAL',
                event_type: null,
                event_subtype: 'Steal',
                game_team_id: opponentTeam.value.id,
                game_player_id: stealPlayerId.value,
                related_game_player_id: playerId,
            });
        }
    }

    emit('submit-play', {
        events,
        correction_reason: props.editingPlay
            ? correctionReason.value || 'Operator play correction'
            : undefined,
    });

    if (!props.editingPlay) {
        resetForm();
    }
}
</script>

<template>
    <div class="flex flex-col gap-4 rounded-xl border border-border bg-card p-3">
        <!-- Header & Edit Mode Banner -->
        <div class="flex items-center justify-between gap-2">
            <div>
                <h2
                    class="text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                >
                    {{
                        editingPlay
                            ? `Editing Play #${editingPlay.sequenceNumber}`
                            : 'Action Recorder'
                    }}
                </h2>
                <p class="text-[11px] text-muted-foreground">
                    <template v-if="selectedPlayer">
                        Selected:
                        <strong class="text-foreground">
                            #{{ selectedPlayer.jerseyNumber ?? '•' }}
                            {{ selectedPlayer.name }}
                        </strong>
                        ({{ actorTeam?.shortName || actorTeam?.name }})
                    </template>
                    <template v-else>
                        Step 1: Select a player from the roster panel
                    </template>
                </p>
            </div>
            <div class="flex items-center gap-1.5">
                <Button
                    v-if="editingPlay"
                    variant="outline"
                    size="sm"
                    class="h-7 px-2 text-xs"
                    @click="emit('cancel-edit')"
                >
                    Cancel Edit
                </Button>
                <Button
                    v-else-if="primaryAction !== null"
                    variant="ghost"
                    size="sm"
                    class="h-7 px-2 text-xs"
                    @click="resetForm"
                >
                    <RotateCcw class="size-3.5" />
                    Reset
                </Button>
            </div>
        </div>

        <!-- 4 Primary Action Buttons ONLY -->
        <div class="grid grid-cols-2 gap-2.5">
            <Button
                type="button"
                size="lg"
                :disabled="!canRecord"
                class="h-14 text-base font-bold tracking-wide transition-all"
                :class="
                    primaryAction === 'MADE'
                        ? 'bg-emerald-600 text-white ring-2 ring-emerald-400 hover:bg-emerald-700'
                        : 'bg-emerald-600/90 text-white hover:bg-emerald-600'
                "
                @click="selectPrimaryAction('MADE')"
            >
                <Check class="size-5" />
                MADE
            </Button>

            <Button
                type="button"
                size="lg"
                :disabled="!canRecord"
                class="h-14 text-base font-bold tracking-wide transition-all"
                :class="
                    primaryAction === 'MISSED'
                        ? 'bg-rose-600 text-white ring-2 ring-rose-400 hover:bg-rose-700'
                        : 'bg-rose-600/90 text-white hover:bg-rose-600'
                "
                @click="selectPrimaryAction('MISSED')"
            >
                <X class="size-5" />
                MISSED
            </Button>

            <Button
                type="button"
                size="lg"
                :disabled="!canRecord"
                class="h-14 text-base font-bold tracking-wide transition-all"
                :class="
                    primaryAction === 'FOUL'
                        ? 'bg-amber-500 text-zinc-950 ring-2 ring-amber-300 hover:bg-amber-600'
                        : 'bg-amber-500/90 text-zinc-950 hover:bg-amber-500'
                "
                @click="selectPrimaryAction('FOUL')"
            >
                <AlertOctagon class="size-5" />
                FOUL
            </Button>

            <Button
                type="button"
                size="lg"
                :disabled="!canRecord"
                class="h-14 text-base font-bold tracking-wide transition-all"
                :class="
                    primaryAction === 'TURNOVER'
                        ? 'bg-orange-600 text-white ring-2 ring-orange-400 hover:bg-orange-700'
                        : 'bg-orange-600/90 text-white hover:bg-orange-600'
                "
                @click="selectPrimaryAction('TURNOVER')"
            >
                <ArrowLeftRight class="size-5" />
                TURNOVER
            </Button>
        </div>

        <div
            v-if="!canRecord"
            class="rounded-lg border border-dashed border-border bg-muted/40 px-3 py-2 text-center text-xs text-muted-foreground"
        >
            Start or resume the game (status LIVE or PAUSED) to record plays.
        </div>

        <!-- Guided Contextual Form -->
        <div
            v-if="primaryAction !== null && canRecord"
            class="flex flex-col gap-3 rounded-lg border border-border bg-background p-3"
        >
            <!-- Step 3: Subtype -->
            <div>
                <Label class="text-xs font-semibold text-muted-foreground">
                    Subtype ({{ primaryAction }})
                </Label>
                <div class="mt-1.5 flex flex-wrap gap-1.5">
                    <Button
                        v-for="item in SUBTYPES[primaryAction]"
                        :key="item"
                        type="button"
                        size="sm"
                        :variant="subtype === item ? 'default' : 'outline'"
                        class="h-7 px-2.5 text-xs"
                        @click="subtype = item"
                    >
                        {{ item }}
                    </Button>
                </div>
            </div>

            <!-- Shot Value (Manual 1 PT / 2 PT) -->
            <div v-if="needsShotDetails" class="flex flex-col gap-2">
                <Label class="text-xs font-semibold text-muted-foreground">
                    Shot Value (Selected Manually by Operator)
                </Label>
                <div class="grid grid-cols-2 gap-2">
                    <Button
                        type="button"
                        :variant="shotValue === 1 ? 'default' : 'outline'"
                        size="sm"
                        @click="shotValue = 1"
                    >
                        1 Point (Inside Arc)
                    </Button>
                    <Button
                        type="button"
                        :variant="shotValue === 2 ? 'default' : 'outline'"
                        size="sm"
                        @click="shotValue = 2"
                    >
                        2 Points (Outside Arc)
                    </Button>
                </div>

                <div
                    class="flex items-center justify-between rounded-md border border-border/70 bg-muted/30 px-2.5 py-1.5 text-xs"
                >
                    <span class="flex items-center gap-1.5 text-muted-foreground">
                        <Target class="size-3.5" />
                        Shot Location:
                    </span>
                    <span class="font-medium text-foreground">
                        <template v-if="courtX !== null && courtY !== null">
                            ({{ courtX }}, {{ courtY }})
                        </template>
                        <template v-else>
                            Optional — click Half Court
                        </template>
                    </span>
                </div>
            </div>

            <!-- Assist (MADE non-FT) -->
            <div v-if="primaryAction === 'MADE' && !isFreeThrowPrimary">
                <Label
                    for="assist-select"
                    class="text-xs font-semibold text-muted-foreground"
                >
                    Assist (Optional Teammate)
                </Label>
                <select
                    id="assist-select"
                    v-model="assistPlayerId"
                    class="mt-1 block w-full rounded-md border border-input bg-background px-2.5 py-1.5 text-sm text-foreground"
                >
                    <option :value="null">No Assist</option>
                    <option
                        v-for="p in teammates"
                        :key="p.id"
                        :value="p.id"
                    >
                        #{{ p.jerseyNumber ?? '•' }} {{ p.name }}
                    </option>
                </select>
            </div>

            <!-- Rebound (MISSED) -->
            <div v-if="primaryAction === 'MISSED'">
                <div class="flex items-center justify-between">
                    <Label
                        for="rebound-select"
                        class="text-xs font-semibold text-muted-foreground"
                    >
                        Rebound (Optional)
                    </Label>
                    <Badge
                        v-if="reboundTypeLabel"
                        variant="secondary"
                        class="text-[10px]"
                    >
                        {{ reboundTypeLabel }}
                    </Badge>
                </div>
                <select
                    id="rebound-select"
                    v-model="reboundPlayerId"
                    class="mt-1 block w-full rounded-md border border-input bg-background px-2.5 py-1.5 text-sm text-foreground"
                >
                    <option :value="null">No Rebound Recorded</option>
                    <optgroup
                        v-for="team in allTeams"
                        :key="team.id"
                        :label="team.name"
                    >
                        <option
                            v-for="p in team.players"
                            :key="p.id"
                            :value="p.id"
                        >
                            #{{ p.jerseyNumber ?? '•' }} {{ p.name }}
                        </option>
                    </optgroup>
                </select>
            </div>

            <!-- Foul Details -->
            <div
                v-if="primaryAction === 'FOUL'"
                class="flex flex-col gap-2.5"
            >
                <div v-if="selectedPlayer === null">
                    <Label
                        class="text-xs font-semibold text-muted-foreground"
                    >
                        Team Foul (No Player Selected)
                    </Label>
                    <div class="mt-1 grid grid-cols-2 gap-2">
                        <Button
                            v-for="team in allTeams"
                            :key="team.id"
                            type="button"
                            size="sm"
                            :variant="
                                foulTeamId === team.id ? 'default' : 'outline'
                            "
                            @click="foulTeamId = team.id"
                        >
                            {{ team.name }}
                        </Button>
                    </div>
                </div>

                <div>
                    <Label
                        for="foul-drawn-select"
                        class="text-xs font-semibold text-muted-foreground"
                    >
                        Foul Drawn By (Optional Opponent)
                    </Label>
                    <select
                        id="foul-drawn-select"
                        v-model="foulDrawnPlayerId"
                        class="mt-1 block w-full rounded-md border border-input bg-background px-2.5 py-1.5 text-sm text-foreground"
                    >
                        <option :value="null">None</option>
                        <option
                            v-for="p in opponentPlayers"
                            :key="p.id"
                            :value="p.id"
                        >
                            #{{ p.jerseyNumber ?? '•' }} {{ p.name }}
                        </option>
                    </select>
                </div>

                <div v-if="foulDrawnPlayerId !== null">
                    <Label
                        class="text-xs font-semibold text-muted-foreground"
                    >
                        Free Throw Consequence
                    </Label>
                    <div class="mt-1 flex gap-2">
                        <Button
                            v-for="cnt in [0, 1, 2] as const"
                            :key="cnt"
                            type="button"
                            size="sm"
                            :variant="
                                freeThrowCount === cnt ? 'default' : 'outline'
                            "
                            @click="freeThrowCount = cnt"
                        >
                            {{ cnt === 0 ? 'No FT' : `${cnt} FT` }}
                        </Button>
                    </div>

                    <div
                        v-if="freeThrowCount > 0"
                        class="mt-2 flex flex-col gap-1.5"
                    >
                        <div
                            v-for="idx in freeThrowCount"
                            :key="idx"
                            class="flex items-center justify-between rounded-md border border-border px-2.5 py-1.5 text-xs"
                        >
                            <span class="font-medium">
                                Free Throw #{{ idx }}
                            </span>
                            <div class="flex gap-1.5">
                                <Button
                                    type="button"
                                    size="sm"
                                    class="h-6 px-2 text-xs"
                                    :variant="
                                        freeThrowResults[idx - 1] === 'MADE'
                                            ? 'default'
                                            : 'outline'
                                    "
                                    @click="freeThrowResults[idx - 1] = 'MADE'"
                                >
                                    Made (+1)
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    class="h-6 px-2 text-xs"
                                    :variant="
                                        freeThrowResults[idx - 1] === 'MISSED'
                                            ? 'destructive'
                                            : 'outline'
                                    "
                                    @click="
                                        freeThrowResults[idx - 1] = 'MISSED'
                                    "
                                >
                                    Missed
                                </Button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Turnover Steal -->
            <div v-if="primaryAction === 'TURNOVER'">
                <Label
                    for="steal-select"
                    class="text-xs font-semibold text-muted-foreground"
                >
                    Steal By (Optional Opponent)
                </Label>
                <select
                    id="steal-select"
                    v-model="stealPlayerId"
                    class="mt-1 block w-full rounded-md border border-input bg-background px-2.5 py-1.5 text-sm text-foreground"
                >
                    <option :value="null">No Steal</option>
                    <option
                        v-for="p in opponentPlayers"
                        :key="p.id"
                        :value="p.id"
                    >
                        #{{ p.jerseyNumber ?? '•' }} {{ p.name }}
                    </option>
                </select>
            </div>

            <!-- Correction Reason when editing -->
            <div v-if="editingPlay">
                <Label
                    for="edit-reason"
                    class="text-xs font-semibold text-muted-foreground"
                >
                    Correction Reason
                </Label>
                <Input
                    id="edit-reason"
                    v-model="correctionReason"
                    placeholder="Reason for updating this play..."
                    class="mt-1 h-8 text-sm"
                />
            </div>

            <!-- Confirm & Save -->
            <Button
                type="button"
                class="mt-1 w-full font-semibold"
                :disabled="!canSubmit"
                @click="handleSubmit"
            >
                {{ editingPlay ? 'Save Play Correction' : 'Confirm & Save Play' }}
            </Button>
        </div>
    </div>
</template>
