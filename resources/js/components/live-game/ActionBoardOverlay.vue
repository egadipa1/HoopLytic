<script setup lang="ts">
import {
    AlertOctagon,
    ArrowLeft,
    ArrowLeftRight,
    Check,
    Crosshair,
    MapPin,
    X,
} from '@lucide/vue';
import { computed } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    ACTION_SUBTYPES,
    type OverlayStage,
    type PendingPlayState,
    getAttackingAndDefendingTeams,
    getFoulActorRule,
    getPrimaryActionEligibility,
} from '@/lib/liveGameEligibility';
import type {
    LiveGamePlay,
    LiveGamePlayer,
    LiveGameTeam,
    PrimaryActionType,
} from '@/types';

const props = defineProps<{
    open: boolean;
    stage: OverlayStage;
    state: PendingPlayState;
    teamA: LiveGameTeam | null;
    teamB: LiveGameTeam | null;
    possessionGameTeamId: number | null;
    editingPlay: LiveGamePlay | null;
    canRecord: boolean;
    processing: boolean;
}>();

const emit = defineEmits<{
    (e: 'update:stage', stage: OverlayStage): void;
    (e: 'select-action', action: PrimaryActionType): void;
    (e: 'select-subtype', subtype: string): void;
    (e: 'select-actor-team', teamId: number): void;
    (e: 'select-actor-player', player: LiveGamePlayer): void;
    (e: 'set-shot-value', value: 1 | 2): void;
    (e: 'set-assist', playerId: number | null): void;
    (
        e: 'set-rebound',
        payload: { type: 'OFFENSIVE' | 'DEFENSIVE' | null; playerId: number | null },
    ): void;
    (e: 'set-steal', playerId: number | null): void;
    (e: 'set-foul-drawn', playerId: number | null): void;
    (e: 'set-ft-count', count: 0 | 1 | 2): void;
    (e: 'toggle-ft-result', index: 0 | 1): void;
    (e: 'set-correction-reason', reason: string): void;
    (e: 'back-to-court'): void;
    (e: 'cancel'): void;
    (e: 'confirm'): void;
}>();

const allTeams = computed(() =>
    [props.teamA, props.teamB].filter((t): t is LiveGameTeam => t !== null),
);

const allPlayers = computed(() => allTeams.value.flatMap((t) => t.players));

const { offenseTeam, defenseTeam } = computed(() =>
    getAttackingAndDefendingTeams(
        props.teamA,
        props.teamB,
        props.possessionGameTeamId,
    ),
).value;

const teamSides = computed(() =>
    getAttackingAndDefendingTeams(
        props.teamA,
        props.teamB,
        props.possessionGameTeamId,
    ),
);

const foulRule = computed(() =>
    props.state.primaryAction === 'FOUL'
        ? getFoulActorRule(props.state.subtype)
        : 'ANY',
);

const eligibleActorTeams = computed<LiveGameTeam[]>(() => {
    const { offenseTeam: off, defenseTeam: def } = teamSides.value;

    if (
        props.state.primaryAction === 'MADE' ||
        props.state.primaryAction === 'MISSED' ||
        props.state.primaryAction === 'TURNOVER'
    ) {
        return off ? [off] : [];
    }

    if (props.state.primaryAction === 'FOUL') {
        if (foulRule.value === 'DEFENSE') {
            return def ? [def] : [];
        }
        if (foulRule.value === 'OFFENSE') {
            return off ? [off] : [];
        }
    }

    return allTeams.value;
});

const activeActorTeam = computed<LiveGameTeam | null>(() => {
    if (props.state.actorTeamId !== null) {
        const matched = eligibleActorTeams.value.find(
            (t) => t.id === props.state.actorTeamId,
        );
        if (matched) {
            return matched;
        }
    }

    return eligibleActorTeams.value[0] ?? null;
});

const actorPlayers = computed<LiveGamePlayer[]>(
    () => activeActorTeam.value?.players ?? [],
);

const selectedActorPlayer = computed<LiveGamePlayer | null>(
    () =>
        allPlayers.value.find((p) => p.id === props.state.actorPlayerId) ??
        null,
);

const opposingTeam = computed<LiveGameTeam | null>(() => {
    if (!activeActorTeam.value) {
        return null;
    }

    return (
        allTeams.value.find((t) => t.id !== activeActorTeam.value?.id) ?? null
    );
});

const isFreeThrowPrimary = computed(
    () =>
        props.state.subtype === 'Free Throw Made' ||
        props.state.subtype === 'Free Throw Missed',
);

const assistTeammates = computed<LiveGamePlayer[]>(() => {
    if (!activeActorTeam.value) {
        return [];
    }

    return activeActorTeam.value.players;
});

const reboundEligiblePlayers = computed<LiveGamePlayer[]>(() => {
    if (props.state.reboundType === 'OFFENSIVE') {
        return activeActorTeam.value?.players ?? [];
    }
    if (props.state.reboundType === 'DEFENSIVE') {
        return opposingTeam.value?.players ?? [];
    }

    return [];
});

const stealEligiblePlayers = computed<LiveGamePlayer[]>(
    () => opposingTeam.value?.players ?? [],
);

const foulDrawnEligiblePlayers = computed<LiveGamePlayer[]>(
    () => opposingTeam.value?.players ?? [],
);

const canProceedToConfirm = computed(() => {
    if (props.state.primaryAction === null || props.state.subtype === '') {
        return false;
    }

    if (props.state.primaryAction === 'FOUL') {
        return (
            props.state.actorPlayerId !== null ||
            activeActorTeam.value !== null
        );
    }

    return props.state.actorPlayerId !== null;
});

function formatPlayerName(playerId: number | null): string {
    if (playerId === null) {
        return 'None';
    }

    const p = allPlayers.value.find((item) => item.id === playerId);
    if (!p) {
        return 'Player';
    }

    return p.jerseyNumber !== null ? `#${p.jerseyNumber} ${p.name}` : p.name;
}

const stageIndex = computed(() => {
    const map: Record<OverlayStage, number> = {
        action: 1,
        subtype: 2,
        details: 3,
        confirm: 4,
    };

    return map[props.stage];
});

function actionEligibility(action: PrimaryActionType) {
    return getPrimaryActionEligibility(
        action,
        props.canRecord,
        props.possessionGameTeamId,
    );
}
</script>

<template>
    <Transition
        enter-active-class="transition duration-150 ease-out"
        enter-from-class="opacity-0 scale-[0.98]"
        enter-to-class="opacity-100 scale-100"
        leave-active-class="transition duration-100 ease-in"
        leave-from-class="opacity-100 scale-100"
        leave-to-class="opacity-0 scale-[0.98]"
    >
        <div
            v-if="open"
            data-test="action-board-overlay"
            class="absolute inset-0 z-20 flex flex-col justify-between overflow-y-auto rounded-xl border border-primary/30 bg-background/88 p-4 shadow-lg backdrop-blur-[2px]"
        >
            <!-- Overlay Top Bar -->
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-border pb-2.5">
                <div class="flex items-center gap-2">
                    <Badge variant="outline" class="text-[11px]">
                        Step {{ stageIndex }} / 4
                    </Badge>
                    <span class="text-xs font-semibold text-foreground">
                        <template v-if="stage === 'action'">
                            Select Action
                        </template>
                        <template v-else-if="stage === 'subtype'">
                            {{ state.primaryAction }} • Choose Subtype
                        </template>
                        <template v-else-if="stage === 'details'">
                            {{ state.primaryAction }} • {{ state.subtype }}
                        </template>
                        <template v-else>
                            Confirm Play
                        </template>
                    </span>
                </div>

                <div class="flex items-center gap-1.5">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="h-7 gap-1 px-2 text-xs"
                        @click="emit('back-to-court')"
                    >
                        <MapPin class="size-3" />
                        Back to Court
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        class="h-7 gap-1 px-2 text-xs text-destructive hover:text-destructive"
                        @click="emit('cancel')"
                    >
                        <X class="size-3.5" />
                        Cancel
                    </Button>
                </div>
            </div>

            <!-- Stage Body -->
            <div class="my-auto flex flex-col gap-4 py-3">
                <!-- STAGE 1: PRIMARY ACTION -->
                <div
                    v-if="stage === 'action'"
                    class="grid grid-cols-2 gap-3"
                >
                    <button
                        v-for="item in [
                            {
                                type: 'MADE' as const,
                                label: 'MADE',
                                desc: 'Field goal or FT scored',
                            },
                            {
                                type: 'MISSED' as const,
                                label: 'MISSED',
                                desc: 'Missed shot + rebound',
                            },
                            {
                                type: 'FOUL' as const,
                                label: 'FOUL',
                                desc: 'Personal, offensive, tech',
                            },
                            {
                                type: 'TURNOVER' as const,
                                label: 'TURNOVER',
                                desc: 'Turnover + optional steal',
                            },
                        ]"
                        :key="item.type"
                        type="button"
                        :disabled="!actionEligibility(item.type).enabled"
                        :title="actionEligibility(item.type).reason ?? undefined"
                        class="flex flex-col items-start gap-1 rounded-xl border border-border bg-card/95 p-3.5 text-left transition-all hover:border-primary disabled:cursor-not-allowed disabled:opacity-45"
                        @click="emit('select-action', item.type)"
                    >
                        <div class="flex items-center gap-2 font-bold text-foreground">
                            <Check
                                v-if="item.type === 'MADE'"
                                class="size-4 text-emerald-500"
                            />
                            <X
                                v-else-if="item.type === 'MISSED'"
                                class="size-4 text-red-500"
                            />
                            <AlertOctagon
                                v-else-if="item.type === 'FOUL'"
                                class="size-4 text-amber-500"
                            />
                            <ArrowLeftRight
                                v-else
                                class="size-4 text-orange-500"
                            />
                            <span>{{ item.label }}</span>
                        </div>
                        <span class="text-[11px] text-muted-foreground">
                            {{
                                actionEligibility(item.type).reason ??
                                item.desc
                            }}
                        </span>
                    </button>
                </div>

                <!-- STAGE 2: SUBTYPE -->
                <div
                    v-else-if="stage === 'subtype' && state.primaryAction"
                    class="flex flex-col gap-3"
                >
                    <p class="text-xs text-muted-foreground">
                        Select the official {{ state.primaryAction }} subtype:
                    </p>
                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                        <Button
                            v-for="sub in ACTION_SUBTYPES[state.primaryAction]"
                            :key="sub"
                            type="button"
                            size="sm"
                            :variant="
                                state.subtype === sub ? 'default' : 'outline'
                            "
                            class="justify-start text-xs"
                            @click="emit('select-subtype', sub)"
                        >
                            {{ sub }}
                        </Button>
                    </div>
                </div>

                <!-- STAGE 3: DETAILS -->
                <div
                    v-else-if="stage === 'details'"
                    class="flex flex-col gap-3.5"
                >
                    <!-- Actor Team Selector (only when multiple teams eligible, e.g. Technical Foul) -->
                    <div
                        v-if="eligibleActorTeams.length > 1"
                        class="flex flex-col gap-1.5"
                    >
                        <Label class="text-[11px] uppercase">
                            Team Committing {{ state.subtype }}
                        </Label>
                        <div class="grid grid-cols-2 gap-2">
                            <Button
                                v-for="t in eligibleActorTeams"
                                :key="t.id"
                                type="button"
                                size="sm"
                                :variant="
                                    activeActorTeam?.id === t.id
                                        ? 'default'
                                        : 'outline'
                                "
                                @click="emit('select-actor-team', t.id)"
                            >
                                {{ t.name }}
                            </Button>
                        </div>
                    </div>

                    <!-- Actor Player Selector -->
                    <div class="flex flex-col gap-1.5">
                        <div class="flex items-center justify-between">
                            <Label class="text-[11px] uppercase">
                                {{
                                    state.primaryAction === 'FOUL'
                                        ? `Fouling Player (${activeActorTeam?.name ?? 'Team'})`
                                        : `Player (${activeActorTeam?.name ?? 'Offense'})`
                                }}
                            </Label>
                            <span
                                v-if="
                                    (state.primaryAction === 'MADE' ||
                                        state.primaryAction === 'MISSED') &&
                                    !isFreeThrowPrimary
                                "
                                class="text-[11px] text-muted-foreground"
                            >
                                <template
                                    v-if="
                                        state.courtX !== null &&
                                        state.courtY !== null
                                    "
                                >
                                    <Crosshair
                                        class="mr-0.5 inline size-3 text-primary"
                                    />
                                    ({{ state.courtX }}, {{ state.courtY }})
                                </template>
                                <template v-else>
                                    No court coordinate set
                                </template>
                            </span>
                        </div>

                        <div
                            v-if="actorPlayers.length > 0"
                            class="flex flex-wrap gap-1.5"
                        >
                            <Button
                                v-for="p in actorPlayers"
                                :key="p.id"
                                type="button"
                                size="sm"
                                :variant="
                                    state.actorPlayerId === p.id
                                        ? 'default'
                                        : 'outline'
                                "
                                class="h-8 text-xs"
                                @click="emit('select-actor-player', p)"
                            >
                                #{{ p.jerseyNumber ?? '•' }} {{ p.name }}
                            </Button>
                        </div>
                        <p v-else class="text-xs text-destructive">
                            No eligible players found for this possession context.
                        </p>
                    </div>

                    <!-- MADE: Shot Value & Teammate Assist -->
                    <template
                        v-if="
                            state.primaryAction === 'MADE' &&
                            !isFreeThrowPrimary
                        "
                    >
                        <div class="flex flex-col gap-1.5">
                            <Label class="text-[11px] uppercase">
                                Shot Value (Manual 1PT / 2PT)
                            </Label>
                            <div class="grid grid-cols-2 gap-2">
                                <Button
                                    type="button"
                                    size="sm"
                                    :variant="
                                        state.shotValue === 1
                                            ? 'default'
                                            : 'outline'
                                    "
                                    @click="emit('set-shot-value', 1)"
                                >
                                    1 Point (Inside Arc)
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    :variant="
                                        state.shotValue === 2
                                            ? 'default'
                                            : 'outline'
                                    "
                                    @click="emit('set-shot-value', 2)"
                                >
                                    2 Points (Outside Arc)
                                </Button>
                            </div>
                        </div>

                        <div class="flex flex-col gap-1.5">
                            <Label class="text-[11px] uppercase">
                                Assist (Teammates Only • Optional)
                            </Label>
                            <div class="flex flex-wrap gap-1.5">
                                <Button
                                    type="button"
                                    size="sm"
                                    :variant="
                                        state.assistPlayerId === null
                                            ? 'default'
                                            : 'outline'
                                    "
                                    class="h-7 text-xs"
                                    @click="emit('set-assist', null)"
                                >
                                    No Assist
                                </Button>
                                <Button
                                    v-for="tm in assistTeammates"
                                    :key="tm.id"
                                    type="button"
                                    size="sm"
                                    :disabled="tm.id === state.actorPlayerId"
                                    :title="
                                        tm.id === state.actorPlayerId
                                            ? 'Pemain ini tidak dapat menjadi assist untuk tembakannya sendiri.'
                                            : undefined
                                    "
                                    :variant="
                                        state.assistPlayerId === tm.id
                                            ? 'default'
                                            : 'outline'
                                    "
                                    class="h-7 text-xs disabled:opacity-40"
                                    @click="emit('set-assist', tm.id)"
                                >
                                    #{{ tm.jerseyNumber ?? '•' }} {{ tm.name }}
                                </Button>
                            </div>
                        </div>
                    </template>

                    <!-- MISSED: Shot Value & Rebound -->
                    <template
                        v-else-if="
                            state.primaryAction === 'MISSED' &&
                            !isFreeThrowPrimary
                        "
                    >
                        <div class="flex flex-col gap-1.5">
                            <Label class="text-[11px] uppercase">
                                Shot Value (Attempted)
                            </Label>
                            <div class="grid grid-cols-2 gap-2">
                                <Button
                                    type="button"
                                    size="sm"
                                    :variant="
                                        state.shotValue === 1
                                            ? 'default'
                                            : 'outline'
                                    "
                                    @click="emit('set-shot-value', 1)"
                                >
                                    1 PT Attempt
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    :variant="
                                        state.shotValue === 2
                                            ? 'default'
                                            : 'outline'
                                    "
                                    @click="emit('set-shot-value', 2)"
                                >
                                    2 PT Attempt
                                </Button>
                            </div>
                        </div>

                        <div class="flex flex-col gap-1.5">
                            <Label class="text-[11px] uppercase">
                                Rebound (Optional)
                            </Label>
                            <div class="flex flex-wrap gap-1.5">
                                <Button
                                    type="button"
                                    size="sm"
                                    :variant="
                                        state.reboundType === null
                                            ? 'default'
                                            : 'outline'
                                    "
                                    class="h-7 text-xs"
                                    @click="
                                        emit('set-rebound', {
                                            type: null,
                                            playerId: null,
                                        })
                                    "
                                >
                                    No Rebound
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    :variant="
                                        state.reboundType === 'OFFENSIVE'
                                            ? 'default'
                                            : 'outline'
                                    "
                                    class="h-7 text-xs"
                                    @click="
                                        emit('set-rebound', {
                                            type: 'OFFENSIVE',
                                            playerId: null,
                                        })
                                    "
                                >
                                    Offensive ({{ activeActorTeam?.name }})
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    :variant="
                                        state.reboundType === 'DEFENSIVE'
                                            ? 'default'
                                            : 'outline'
                                    "
                                    class="h-7 text-xs"
                                    @click="
                                        emit('set-rebound', {
                                            type: 'DEFENSIVE',
                                            playerId: null,
                                        })
                                    "
                                >
                                    Defensive ({{ opposingTeam?.name }})
                                </Button>
                            </div>

                            <div
                                v-if="state.reboundType !== null"
                                class="flex flex-wrap gap-1.5 pt-1"
                            >
                                <Button
                                    v-for="rp in reboundEligiblePlayers"
                                    :key="rp.id"
                                    type="button"
                                    size="sm"
                                    :variant="
                                        state.reboundPlayerId === rp.id
                                            ? 'default'
                                            : 'outline'
                                    "
                                    class="h-7 text-xs"
                                    @click="
                                        emit('set-rebound', {
                                            type: state.reboundType,
                                            playerId: rp.id,
                                        })
                                    "
                                >
                                    #{{ rp.jerseyNumber ?? '•' }} {{ rp.name }}
                                </Button>
                            </div>
                        </div>
                    </template>

                    <!-- TURNOVER: Optional Steal -->
                    <div
                        v-else-if="state.primaryAction === 'TURNOVER'"
                        class="flex flex-col gap-1.5"
                    >
                        <Label class="text-[11px] uppercase">
                            Steal by {{ opposingTeam?.name ?? 'Defense' }} (Optional)
                        </Label>
                        <div class="flex flex-wrap gap-1.5">
                            <Button
                                type="button"
                                size="sm"
                                :variant="
                                    state.stealPlayerId === null
                                        ? 'default'
                                        : 'outline'
                                "
                                class="h-7 text-xs"
                                @click="emit('set-steal', null)"
                            >
                                No Steal
                            </Button>
                            <Button
                                v-for="sp in stealEligiblePlayers"
                                :key="sp.id"
                                type="button"
                                size="sm"
                                :variant="
                                    state.stealPlayerId === sp.id
                                        ? 'default'
                                        : 'outline'
                                "
                                class="h-7 text-xs"
                                @click="emit('set-steal', sp.id)"
                            >
                                #{{ sp.jerseyNumber ?? '•' }} {{ sp.name }}
                            </Button>
                        </div>
                    </div>

                    <!-- FOUL: Foul Drawn & Free Throws -->
                    <div
                        v-else-if="state.primaryAction === 'FOUL'"
                        class="flex flex-col gap-3"
                    >
                        <div class="flex flex-col gap-1.5">
                            <Label class="text-[11px] uppercase">
                                Foul Drawn by
                                {{ opposingTeam?.name ?? 'Opponent' }} (Optional)
                            </Label>
                            <div class="flex flex-wrap gap-1.5">
                                <Button
                                    type="button"
                                    size="sm"
                                    :variant="
                                        state.foulDrawnPlayerId === null
                                            ? 'default'
                                            : 'outline'
                                    "
                                    class="h-7 text-xs"
                                    @click="emit('set-foul-drawn', null)"
                                >
                                    None
                                </Button>
                                <Button
                                    v-for="op in foulDrawnEligiblePlayers"
                                    :key="op.id"
                                    type="button"
                                    size="sm"
                                    :variant="
                                        state.foulDrawnPlayerId === op.id
                                            ? 'default'
                                            : 'outline'
                                    "
                                    class="h-7 text-xs"
                                    @click="emit('set-foul-drawn', op.id)"
                                >
                                    #{{ op.jerseyNumber ?? '•' }} {{ op.name }}
                                </Button>
                            </div>
                        </div>

                        <div
                            v-if="state.foulDrawnPlayerId !== null"
                            class="flex flex-col gap-2"
                        >
                            <Label class="text-[11px] uppercase">
                                Free Throws
                            </Label>
                            <div class="flex flex-wrap items-center gap-1.5">
                                <Button
                                    v-for="cnt in ([0, 1, 2] as const)"
                                    :key="cnt"
                                    type="button"
                                    size="sm"
                                    :variant="
                                        state.freeThrowCount === cnt
                                            ? 'default'
                                            : 'outline'
                                    "
                                    class="h-7 text-xs"
                                    @click="emit('set-ft-count', cnt)"
                                >
                                    {{ cnt }} FT
                                </Button>
                            </div>
                            <div
                                v-if="state.freeThrowCount > 0"
                                class="flex flex-wrap gap-2"
                            >
                                <Button
                                    v-for="idx in state.freeThrowCount === 1
                                        ? ([0] as const)
                                        : ([0, 1] as const)"
                                    :key="idx"
                                    type="button"
                                    size="sm"
                                    :variant="
                                        state.freeThrowResults[idx] === 'MADE'
                                            ? 'default'
                                            : 'destructive'
                                    "
                                    class="h-7 text-xs"
                                    @click="emit('toggle-ft-result', idx)"
                                >
                                    FT #{{ idx + 1 }}:
                                    {{ state.freeThrowResults[idx] }}
                                </Button>
                            </div>
                        </div>
                    </div>

                    <!-- Correction Reason (Edit Mode Only) -->
                    <div v-if="editingPlay" class="flex flex-col gap-1">
                        <Label for="overlay-reason" class="text-[11px] uppercase">
                            Correction Reason
                        </Label>
                        <Input
                            id="overlay-reason"
                            :model-value="state.correctionReason"
                            placeholder="Reason for editing this play"
                            @update:model-value="
                                (v) => emit('set-correction-reason', String(v))
                            "
                        />
                    </div>
                </div>

                <!-- STAGE 4: CONFIRMATION -->
                <div
                    v-else-if="stage === 'confirm'"
                    class="flex flex-col gap-3 rounded-xl border border-border bg-card p-4"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-sm font-bold text-foreground">
                            {{ state.primaryAction }} — {{ state.subtype }}
                        </span>
                        <Badge
                            v-if="
                                (state.primaryAction === 'MADE' ||
                                    state.primaryAction === 'MISSED') &&
                                !isFreeThrowPrimary
                            "
                            variant="secondary"
                        >
                            {{ state.shotValue }} PT
                        </Badge>
                    </div>

                    <div class="grid grid-cols-1 gap-1.5 text-xs sm:grid-cols-2">
                        <div>
                            <span class="text-muted-foreground">Team: </span>
                            <span class="font-medium">
                                {{ activeActorTeam?.name ?? '—' }}
                            </span>
                        </div>
                        <div>
                            <span class="text-muted-foreground">Player: </span>
                            <span class="font-medium">
                                {{
                                    selectedActorPlayer
                                        ? formatPlayerName(selectedActorPlayer.id)
                                        : 'Team / Unspecified'
                                }}
                            </span>
                        </div>
                        <div
                            v-if="
                                state.courtX !== null &&
                                state.courtY !== null &&
                                !isFreeThrowPrimary
                            "
                        >
                            <span class="text-muted-foreground">Court: </span>
                            <span class="font-mono font-medium">
                                ({{ state.courtX }}, {{ state.courtY }})
                            </span>
                        </div>
                        <div v-if="state.assistPlayerId !== null">
                            <span class="text-muted-foreground">Assist: </span>
                            <span class="font-medium">
                                {{ formatPlayerName(state.assistPlayerId) }}
                            </span>
                        </div>
                        <div v-if="state.reboundPlayerId !== null">
                            <span class="text-muted-foreground">Rebound: </span>
                            <span class="font-medium">
                                {{ state.reboundType }} •
                                {{ formatPlayerName(state.reboundPlayerId) }}
                            </span>
                        </div>
                        <div v-if="state.stealPlayerId !== null">
                            <span class="text-muted-foreground">Steal: </span>
                            <span class="font-medium">
                                {{ formatPlayerName(state.stealPlayerId) }}
                            </span>
                        </div>
                        <div v-if="state.foulDrawnPlayerId !== null">
                            <span class="text-muted-foreground">
                                Foul Drawn:{' '}
                            </span>
                            <span class="font-medium">
                                {{ formatPlayerName(state.foulDrawnPlayerId) }}
                            </span>
                        </div>
                        <div v-if="state.freeThrowCount > 0">
                            <span class="text-muted-foreground">
                                Free Throws:{' '}
                            </span>
                            <span class="font-medium">
                                {{
                                    state.freeThrowResults
                                        .slice(0, state.freeThrowCount)
                                        .join(', ')
                                }}
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Overlay Footer Navigation -->
            <div class="flex items-center justify-between gap-2 border-t border-border pt-2.5">
                <div>
                    <Button
                        v-if="stage === 'subtype'"
                        type="button"
                        variant="ghost"
                        size="sm"
                        @click="emit('update:stage', 'action')"
                    >
                        <ArrowLeft class="size-3.5" />
                        Back
                    </Button>
                    <Button
                        v-else-if="stage === 'details'"
                        type="button"
                        variant="ghost"
                        size="sm"
                        @click="emit('update:stage', 'subtype')"
                    >
                        <ArrowLeft class="size-3.5" />
                        Back
                    </Button>
                    <Button
                        v-else-if="stage === 'confirm'"
                        type="button"
                        variant="ghost"
                        size="sm"
                        @click="emit('update:stage', 'details')"
                    >
                        <ArrowLeft class="size-3.5" />
                        Back
                    </Button>
                </div>

                <div class="flex items-center gap-2">
                    <Button
                        v-if="stage === 'details'"
                        type="button"
                        size="sm"
                        :disabled="!canProceedToConfirm"
                        @click="emit('update:stage', 'confirm')"
                    >
                        Review & Confirm
                    </Button>
                    <Button
                        v-else-if="stage === 'confirm'"
                        type="button"
                        size="sm"
                        :disabled="processing || !canProceedToConfirm"
                        @click="emit('confirm')"
                    >
                        {{
                            processing
                                ? 'Saving...'
                                : editingPlay
                                  ? 'Update Play'
                                  : 'Confirm & Save'
                        }}
                    </Button>
                </div>
            </div>
        </div>
    </Transition>
</template>
