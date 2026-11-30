<script setup lang="ts">
import {
    AlertOctagon,
    ArrowLeftRight,
    Check,
    Crosshair,
    Layers,
    X,
} from '@lucide/vue';
import { computed } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { getPrimaryActionEligibility } from '@/lib/liveGameEligibility';
import type {
    LiveGamePlay,
    LiveGamePlayer,
    LiveGameTeam,
    PrimaryActionType,
} from '@/types';

const props = defineProps<{
    teamA: LiveGameTeam | null;
    teamB: LiveGameTeam | null;
    selectedPlayer: LiveGamePlayer | null;
    possessionGameTeamId: number | null;
    courtX: number | null;
    courtY: number | null;
    editingPlay: LiveGamePlay | null;
    canRecord: boolean;
    overlayOpen: boolean;
    activeAction: PrimaryActionType | null;
    processing: boolean;
}>();

const emit = defineEmits<{
    (e: 'launch-action', action: PrimaryActionType): void;
    (e: 'open-flow'): void;
    (e: 'cancel-edit'): void;
}>();

const possessionTeam = computed<LiveGameTeam | null>(() => {
    if (props.possessionGameTeamId === null) {
        return null;
    }

    return (
        [props.teamA, props.teamB].find(
            (t) => t?.id === props.possessionGameTeamId,
        ) ?? null
    );
});

const madeEligibility = computed(() =>
    getPrimaryActionEligibility(
        'MADE',
        props.canRecord,
        props.possessionGameTeamId,
    ),
);
const missedEligibility = computed(() =>
    getPrimaryActionEligibility(
        'MISSED',
        props.canRecord,
        props.possessionGameTeamId,
    ),
);
const foulEligibility = computed(() =>
    getPrimaryActionEligibility(
        'FOUL',
        props.canRecord,
        props.possessionGameTeamId,
    ),
);
const turnoverEligibility = computed(() =>
    getPrimaryActionEligibility(
        'TURNOVER',
        props.canRecord,
        props.possessionGameTeamId,
    ),
);
</script>

<template>
    <div class="flex flex-col gap-3 rounded-xl border border-border bg-card p-3">
        <div class="flex items-center justify-between gap-2">
            <div>
                <h2
                    class="text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                >
                    {{
                        editingPlay
                            ? `Editing Play #${editingPlay.sequenceNumber}`
                            : 'Action'
                    }}
                </h2>
                <p class="text-[11px] text-muted-foreground">
                    Choose an action to open the guided overlay on the Board.
                </p>
            </div>
            <Button
                v-if="editingPlay"
                variant="ghost"
                size="sm"
                class="h-7 px-2 text-xs"
                @click="emit('cancel-edit')"
            >
                <X class="size-3.5" />
                Cancel Edit
            </Button>
        </div>

        <!-- Active Context Summary -->
        <div
            class="flex flex-col gap-1.5 rounded-lg border border-border bg-muted/30 p-2.5 text-xs"
        >
            <div class="flex items-center justify-between gap-2">
                <span class="text-muted-foreground">Offense:</span>
                <Badge v-if="possessionTeam" variant="outline" class="text-[11px]">
                    {{ possessionTeam.name }}
                </Badge>
                <span v-else class="text-amber-600 dark:text-amber-400">
                    Not set
                </span>
            </div>

            <div class="flex items-center justify-between gap-2">
                <span class="text-muted-foreground">Player:</span>
                <span v-if="selectedPlayer" class="font-semibold text-foreground">
                    #{{ selectedPlayer.jerseyNumber ?? '•' }}
                    {{ selectedPlayer.name }}
                </span>
                <span v-else class="text-muted-foreground">
                    Select on left or in overlay
                </span>
            </div>

            <div class="flex items-center justify-between gap-2">
                <span class="text-muted-foreground">Shot Point:</span>
                <span
                    v-if="courtX !== null && courtY !== null"
                    class="inline-flex items-center gap-1 font-mono font-medium text-primary"
                >
                    <Crosshair class="size-3" />
                    ({{ courtX }}, {{ courtY }})
                </span>
                <span v-else class="text-muted-foreground">
                    Click court to mark
                </span>
            </div>
        </div>

        <!-- 4 Primary Action Triggers -->
        <div class="grid grid-cols-2 gap-2 md:grid-cols-1">
            <div>
                <Button
                    type="button"
                    size="lg"
                    class="w-full justify-start gap-2"
                    :variant="activeAction === 'MADE' ? 'default' : 'outline'"
                    :disabled="!madeEligibility.enabled || processing"
                    :title="madeEligibility.reason ?? undefined"
                    @click="emit('launch-action', 'MADE')"
                >
                    <Check class="size-4 text-emerald-500" />
                    <span>MADE</span>
                </Button>
                <p
                    v-if="!madeEligibility.enabled && madeEligibility.reason"
                    class="mt-1 text-[10px] text-muted-foreground"
                >
                    {{ madeEligibility.reason }}
                </p>
            </div>

            <div>
                <Button
                    type="button"
                    size="lg"
                    class="w-full justify-start gap-2"
                    :variant="activeAction === 'MISSED' ? 'default' : 'outline'"
                    :disabled="!missedEligibility.enabled || processing"
                    :title="missedEligibility.reason ?? undefined"
                    @click="emit('launch-action', 'MISSED')"
                >
                    <X class="size-4 text-red-500" />
                    <span>MISSED</span>
                </Button>
            </div>

            <div>
                <Button
                    type="button"
                    size="lg"
                    class="w-full justify-start gap-2"
                    :variant="activeAction === 'FOUL' ? 'default' : 'outline'"
                    :disabled="!foulEligibility.enabled || processing"
                    :title="foulEligibility.reason ?? undefined"
                    @click="emit('launch-action', 'FOUL')"
                >
                    <AlertOctagon class="size-4 text-amber-500" />
                    <span>FOUL</span>
                </Button>
            </div>

            <div>
                <Button
                    type="button"
                    size="lg"
                    class="w-full justify-start gap-2"
                    :variant="
                        activeAction === 'TURNOVER' ? 'default' : 'outline'
                    "
                    :disabled="!turnoverEligibility.enabled || processing"
                    :title="turnoverEligibility.reason ?? undefined"
                    @click="emit('launch-action', 'TURNOVER')"
                >
                    <ArrowLeftRight class="size-4 text-orange-500" />
                    <span>TURNOVER</span>
                </Button>
            </div>
        </div>

        <Button
            type="button"
            variant="secondary"
            size="sm"
            class="w-full gap-1.5"
            :disabled="!canRecord || processing"
            @click="emit('open-flow')"
        >
            <Layers class="size-3.5" />
            {{ overlayOpen ? 'Overlay Active on Board' : 'Guided Action Flow' }}
        </Button>
    </div>
</template>
