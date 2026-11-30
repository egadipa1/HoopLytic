<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { setPossession } from '@/actions/App/Http/Controllers/LiveGameController';
import {
    endPeriod,
    finish,
    pause,
    resume,
    start,
    startNextPeriod,
} from '@/actions/App/Http/Controllers/LiveGameLifecycleController';
import {
    store as storePlay,
    update as updatePlay,
    voidMethod as voidPlay,
} from '@/actions/App/Http/Controllers/LiveGamePlayController';
import ActionBoardOverlay from '@/components/live-game/ActionBoardOverlay.vue';
import ActionLauncherPanel from '@/components/live-game/ActionLauncherPanel.vue';
import GameLogPanel from '@/components/live-game/GameLogPanel.vue';
import HalfCourtChart, {
    type ShotMarker,
} from '@/components/live-game/HalfCourtChart.vue';
import LiveStatisticsPanel from '@/components/live-game/LiveStatisticsPanel.vue';
import ScoreboardHeader from '@/components/live-game/ScoreboardHeader.vue';
import TeamPlayerPanel from '@/components/live-game/TeamPlayerPanel.vue';
import WinConditionBanner from '@/components/live-game/WinConditionBanner.vue';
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
import {
    ACTION_SUBTYPES,
    type OverlayStage,
    type PendingPlayState,
    buildPlayEventPayloads,
    createEmptyPendingPlayState,
    getEligibleActorTeamId,
    getPlayerPanelEligibility,
    getPrimaryActionEligibility,
    hydratePendingStateFromPlay,
} from '@/lib/liveGameEligibility';
import { dashboard } from '@/routes';
import { index as gamesIndex } from '@/routes/games';
import type {
    LiveGameData,
    LiveGameOutcome,
    LiveGamePeriod,
    LiveGamePlay,
    LiveGamePlayer,
    LiveGameStatistics,
    LiveGameTeam,
    PrimaryActionType,
    ShotChartAnalytics,
    Team,
} from '@/types';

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
            { title: 'Live Game', href: '#' },
        ],
    }),
});

const props = defineProps<{
    game: LiveGameData;
    teams: {
        A: LiveGameTeam | null;
        B: LiveGameTeam | null;
    };
    periods: LiveGamePeriod[];
    plays: LiveGamePlay[];
    outcome: LiveGameOutcome;
    statistics: LiveGameStatistics;
    shotChart: ShotChartAnalytics;
    realtime: {
        reverbConfigured: boolean;
        pollIntervalMs: number;
    };
}>();

const processing = ref(false);
const reloading = ref(false);
const errorMessage = ref<string | null>(null);

// Single source of truth for pending action & overlay flow
const pending = ref<PendingPlayState>(createEmptyPendingPlayState());
const overlayOpen = ref(false);
const overlayStage = ref<OverlayStage>('action');
const editingPlay = ref<LiveGamePlay | null>(null);

// Dialog states (non-stacking)
const showStartDialog = ref(false);
const initialPossessionTeamId = ref<number | null>(props.teams.A?.id ?? null);

const showFinishDialog = ref(false);
const playToVoid = ref<LiveGamePlay | null>(null);
const voidReason = ref('');

// Authoritative clock visual sync
const syncClientTimestamp = ref(Date.now());
const displayClockSeconds = ref(props.game.clockRemainingSeconds);

function recalculateDisplayClock(): void {
    if (!props.game.clockRunning || props.game.status !== 'LIVE') {
        displayClockSeconds.value = Math.max(
            0,
            props.game.clockRemainingSeconds,
        );
        return;
    }

    const elapsed = Math.max(
        0,
        Math.floor((Date.now() - syncClientTimestamp.value) / 1000),
    );
    displayClockSeconds.value = Math.max(
        0,
        props.game.clockRemainingSeconds - elapsed,
    );
}

watch(
    () => [
        props.game.clockRemainingSeconds,
        props.game.clockRunning,
        props.game.serverNow,
        props.game.status,
    ],
    () => {
        syncClientTimestamp.value = Date.now();
        recalculateDisplayClock();
    },
    { immediate: true },
);

let clockInterval: ReturnType<typeof setInterval> | null = null;
let pollInterval: ReturnType<typeof setInterval> | null = null;

onMounted(() => {
    clockInterval = setInterval(recalculateDisplayClock, 500);

    pollInterval = setInterval(() => {
        if (
            props.game.status === 'LIVE' &&
            !processing.value &&
            !reloading.value &&
            editingPlay.value === null &&
            playToVoid.value === null &&
            !overlayOpen.value
        ) {
            reloadAuthoritativeState();
        }
    }, props.realtime.pollIntervalMs || 5000);
});

onUnmounted(() => {
    if (clockInterval !== null) {
        clearInterval(clockInterval);
    }
    if (pollInterval !== null) {
        clearInterval(pollInterval);
    }
});

const activePeriod = computed<LiveGamePeriod | null>(
    () =>
        props.periods.find(
            (p) => p.periodNumber === props.game.currentPeriodNumber,
        ) ?? null,
);

const teamAStats = computed(() => props.statistics.teams?.A ?? null);
const teamBStats = computed(() => props.statistics.teams?.B ?? null);

const allPlayers = computed<LiveGamePlayer[]>(() => [
    ...(props.teams.A?.players ?? []),
    ...(props.teams.B?.players ?? []),
]);

const selectedPlayer = computed<LiveGamePlayer | null>(
    () =>
        allPlayers.value.find((p) => p.id === pending.value.actorPlayerId) ??
        null,
);

const canRecordPlays = computed(
    () => props.game.status === 'LIVE' || props.game.status === 'PAUSED',
);

const isCourtInteractive = computed(
    () => canRecordPlays.value && !overlayOpen.value,
);

const shotMarkers = computed<ShotMarker[]>(() => {
    const markers: ShotMarker[] = [];

    for (const play of props.plays) {
        if (play.voidedAt !== null) {
            continue;
        }

        for (const ev of play.events) {
            if (
                ev.voidedAt === null &&
                ev.eventRole === 'PRIMARY' &&
                (ev.eventType === 'MADE' || ev.eventType === 'MISSED') &&
                ev.courtX !== null &&
                ev.courtY !== null
            ) {
                markers.push({
                    id: ev.id,
                    x: ev.courtX,
                    y: ev.courtY,
                    made: ev.eventType === 'MADE',
                    shotValue: ev.shotValue,
                    label: `${ev.eventType} (${ev.shotValue ?? 1}PT)`,
                });
            }
        }
    }

    return markers;
});

function syncActorEligibilityAfterChange(): void {
    const eligibleTeamId = getEligibleActorTeamId(
        pending.value.primaryAction,
        pending.value.subtype,
        props.game.possessionGameTeamId,
        props.teams.A,
        props.teams.B,
        pending.value.actorTeamId,
    );

    pending.value.actorTeamId = eligibleTeamId;

    if (pending.value.actorPlayerId !== null) {
        const currentPlayer = allPlayers.value.find(
            (p) => p.id === pending.value.actorPlayerId,
        );
        if (
            !currentPlayer ||
            !getPlayerPanelEligibility(
                currentPlayer,
                pending.value.primaryAction,
                pending.value.subtype,
                props.game.possessionGameTeamId,
                props.teams.A,
                props.teams.B,
            ).enabled
        ) {
            pending.value.actorPlayerId = null;
        }
    }
}

function selectPrimaryAction(
    action: PrimaryActionType,
    targetStage: OverlayStage = 'subtype',
): void {
    const eligibility = getPrimaryActionEligibility(
        action,
        canRecordPlays.value,
        props.game.possessionGameTeamId,
    );

    if (!eligibility.enabled) {
        return;
    }

    pending.value.primaryAction = action;
    if (!ACTION_SUBTYPES[action].includes(pending.value.subtype)) {
        pending.value.subtype = ACTION_SUBTYPES[action][0];
    }

    // Clear unrelated secondary fields when switching action
    pending.value.assistPlayerId = null;
    pending.value.reboundType = null;
    pending.value.reboundPlayerId = null;
    pending.value.stealPlayerId = null;
    pending.value.foulDrawnPlayerId = null;
    pending.value.freeThrowCount = 0;

    syncActorEligibilityAfterChange();
    overlayStage.value = targetStage;
    overlayOpen.value = true;
}

function handleOpenFlow(): void {
    if (!canRecordPlays.value) {
        return;
    }

    overlayStage.value =
        pending.value.primaryAction === null ? 'action' : 'details';
    overlayOpen.value = true;
}

function handleSelectSubtype(sub: string): void {
    pending.value.subtype = sub;
    pending.value.foulDrawnPlayerId = null;
    pending.value.freeThrowCount = 0;
    syncActorEligibilityAfterChange();
    overlayStage.value = 'details';
}

function handleSelectActorTeam(teamId: number): void {
    pending.value.actorTeamId = teamId;
    if (selectedPlayer.value && selectedPlayer.value.gameTeamId !== teamId) {
        pending.value.actorPlayerId = null;
    }
    pending.value.assistPlayerId = null;
    pending.value.reboundPlayerId = null;
    pending.value.stealPlayerId = null;
    pending.value.foulDrawnPlayerId = null;
}

function handleSelectPlayer(player: LiveGamePlayer): void {
    pending.value.actorPlayerId = player.id;
    pending.value.actorTeamId = player.gameTeamId;
    if (pending.value.assistPlayerId === player.id) {
        pending.value.assistPlayerId = null;
    }
}

function handleCancelOverlay(): void {
    overlayOpen.value = false;
    overlayStage.value = 'action';
    editingPlay.value = null;
    pending.value = createEmptyPendingPlayState();
}

function handleBackToCourt(): void {
    overlayOpen.value = false;
}

function handleEditPlay(play: LiveGamePlay): void {
    editingPlay.value = play;
    pending.value = hydratePendingStateFromPlay(play);
    overlayStage.value = 'details';
    overlayOpen.value = true;
}

function handleErrors(errors: Record<string, string>): void {
    const first = Object.values(errors)[0];
    errorMessage.value = first || 'Request failed. Please verify your input.';
}

function reloadAuthoritativeState(): void {
    if (processing.value || reloading.value) {
        return;
    }

    reloading.value = true;
    router.reload({
        only: [
            'game',
            'teams',
            'periods',
            'plays',
            'outcome',
            'statistics',
            'shotChart',
        ],
        onFinish: () => {
            reloading.value = false;
        },
    });
}

function runAction(
    routeDef: { url: string; method: 'post' | 'patch' },
    data: Record<string, unknown> = {},
    onSuccess?: () => void,
): void {
    if (processing.value) {
        return;
    }

    processing.value = true;
    errorMessage.value = null;

    router.visit(routeDef.url, {
        method: routeDef.method,
        data: data as Record<string, never>,
        only: [
            'game',
            'teams',
            'periods',
            'plays',
            'outcome',
            'statistics',
            'shotChart',
            'flash',
        ],
        preserveScroll: true,
        onError: (errors) => handleErrors(errors),
        onSuccess: () => {
            if (onSuccess) {
                onSuccess();
            }
        },
        onFinish: () => {
            processing.value = false;
        },
    });
}

function handleStartGame(): void {
    runAction(
        start({ game: props.game.id }),
        {
            initial_possession_game_team_id: initialPossessionTeamId.value,
            start_clock: true,
        },
        () => {
            showStartDialog.value = false;
        },
    );
}

function handleFinishGame(): void {
    runAction(
        finish({ game: props.game.id }),
        {
            operator_confirmed: true,
        },
        () => {
            showFinishDialog.value = false;
        },
    );
}

function handleConfirmPendingPlay(): void {
    if (processing.value) {
        return;
    }

    const events = buildPlayEventPayloads(
        pending.value,
        props.teams.A,
        props.teams.B,
    );

    if (events.length === 0) {
        return;
    }

    if (editingPlay.value !== null) {
        const targetPlayId = editingPlay.value.id;
        runAction(
            updatePlay({ game: props.game.id, play: targetPlayId }),
            {
                events,
                correction_reason:
                    pending.value.correctionReason.trim() ||
                    'Operator play correction',
            },
            () => {
                editingPlay.value = null;
                overlayOpen.value = false;
                overlayStage.value = 'action';
                pending.value = createEmptyPendingPlayState();
            },
        );
        return;
    }

    runAction(
        storePlay({ game: props.game.id }),
        {
            game_period_id: activePeriod.value?.id,
            clock_seconds: displayClockSeconds.value,
            idempotency_key:
                typeof crypto !== 'undefined' && 'randomUUID' in crypto
                    ? crypto.randomUUID()
                    : `${Date.now()}-${Math.random()}`,
            events,
        },
        () => {
            overlayOpen.value = false;
            overlayStage.value = 'action';
            pending.value = createEmptyPendingPlayState();
        },
    );
}

function handleVoidPlay(): void {
    if (playToVoid.value === null || voidReason.value.trim().length < 2) {
        return;
    }

    runAction(
        voidPlay({ game: props.game.id, play: playToVoid.value.id }),
        {
            correction_reason: voidReason.value.trim(),
        },
        () => {
            playToVoid.value = null;
            voidReason.value = '';
        },
    );
}
</script>

<template>
    <div class="flex flex-1 flex-col gap-4 p-4">
        <Head
            :title="`Live: ${teams.A?.name ?? 'Team A'} vs ${teams.B?.name ?? 'Team B'}`"
        />

        <!-- Error Alert -->
        <div
            v-if="errorMessage"
            class="flex items-center justify-between gap-2 rounded-lg border border-destructive/40 bg-destructive/10 px-4 py-2.5 text-sm text-destructive"
        >
            <span>{{ errorMessage }}</span>
            <button
                type="button"
                class="text-xs font-semibold underline"
                @click="errorMessage = null"
            >
                Dismiss
            </button>
        </div>

        <!-- TOP: Timer & Scoreboard Header -->
        <ScoreboardHeader
            :game="game"
            :team-a="teams.A"
            :team-b="teams.B"
            :team-a-stats="teamAStats"
            :team-b-stats="teamBStats"
            :active-period="activePeriod"
            :display-clock-seconds="displayClockSeconds"
            :processing="processing"
            @start-game="showStartDialog = true"
            @pause-game="runAction(pause({ game: game.id }))"
            @resume-game="runAction(resume({ game: game.id }))"
            @end-period="runAction(endPeriod({ game: game.id }))"
            @next-period="runAction(startNextPeriod({ game: game.id }))"
            @finish-game="showFinishDialog = true"
            @set-possession="
                (teamId) =>
                    runAction(setPossession({ game: game.id }), {
                        game_team_id: teamId,
                    })
            "
            @refresh="reloadAuthoritativeState"
        />

        <!-- Win Condition / Overtime Alert Banner -->
        <WinConditionBanner
            :game="game"
            :outcome="outcome"
            :team-a="teams.A"
            :team-b="teams.B"
            :processing="processing"
            @finish-game="showFinishDialog = true"
            @start-overtime="runAction(startNextPeriod({ game: game.id }))"
        />

        <!-- MAIN WORKSPACE: Players (Left) | Board + Overlay (Center) | Action (Right) -->
        <div class="grid grid-cols-1 gap-4 md:grid-cols-12">
            <!-- Left: Team & Player Panel -->
            <div class="md:col-span-3">
                <TeamPlayerPanel
                    :team-a="teams.A"
                    :team-b="teams.B"
                    :selected-player-id="pending.actorPlayerId"
                    :possession-game-team-id="game.possessionGameTeamId"
                    :active-action="pending.primaryAction"
                    :active-subtype="pending.subtype"
                    :disabled="!canRecordPlays"
                    @select-player="handleSelectPlayer"
                    @clear-player="pending.actorPlayerId = null"
                />
            </div>

            <!-- Center: Board + Guided Action Overlay -->
            <div class="relative md:col-span-6">
                <HalfCourtChart
                    :selected-x="pending.courtX"
                    :selected-y="pending.courtY"
                    :shots="shotMarkers"
                    :interactive="isCourtInteractive"
                    @select-coordinates="
                        (c) => {
                            pending.courtX = c.x;
                            pending.courtY = c.y;
                        }
                    "
                    @clear-coordinates="
                        () => {
                            pending.courtX = null;
                            pending.courtY = null;
                        }
                    "
                />

                <ActionBoardOverlay
                    :open="overlayOpen"
                    :stage="overlayStage"
                    :state="pending"
                    :team-a="teams.A"
                    :team-b="teams.B"
                    :possession-game-team-id="game.possessionGameTeamId"
                    :editing-play="editingPlay"
                    :can-record="canRecordPlays"
                    :processing="processing"
                    @update:stage="(s) => (overlayStage = s)"
                    @select-action="(a) => selectPrimaryAction(a, 'subtype')"
                    @select-subtype="handleSelectSubtype"
                    @select-actor-team="handleSelectActorTeam"
                    @select-actor-player="handleSelectPlayer"
                    @set-shot-value="(v) => (pending.shotValue = v)"
                    @set-assist="(id) => (pending.assistPlayerId = id)"
                    @set-rebound="
                        ({ type, playerId }) => {
                            pending.reboundType = type;
                            pending.reboundPlayerId = playerId;
                        }
                    "
                    @set-steal="(id) => (pending.stealPlayerId = id)"
                    @set-foul-drawn="
                        (id) => {
                            pending.foulDrawnPlayerId = id;
                            if (id === null) {
                                pending.freeThrowCount = 0;
                            }
                        }
                    "
                    @set-ft-count="(c) => (pending.freeThrowCount = c)"
                    @toggle-ft-result="
                        (idx) => {
                            pending.freeThrowResults[idx] =
                                pending.freeThrowResults[idx] === 'MADE'
                                    ? 'MISSED'
                                    : 'MADE';
                        }
                    "
                    @set-correction-reason="
                        (r) => (pending.correctionReason = r)
                    "
                    @back-to-court="handleBackToCourt"
                    @cancel="handleCancelOverlay"
                    @confirm="handleConfirmPendingPlay"
                />
            </div>

            <!-- Right: Action Launcher Panel -->
            <div class="md:col-span-3">
                <ActionLauncherPanel
                    :team-a="teams.A"
                    :team-b="teams.B"
                    :selected-player="selectedPlayer"
                    :possession-game-team-id="game.possessionGameTeamId"
                    :court-x="pending.courtX"
                    :court-y="pending.courtY"
                    :editing-play="editingPlay"
                    :can-record="canRecordPlays"
                    :overlay-open="overlayOpen"
                    :active-action="pending.primaryAction"
                    :processing="processing"
                    @launch-action="(a) => selectPrimaryAction(a, 'subtype')"
                    @open-flow="handleOpenFlow"
                    @cancel-edit="handleCancelOverlay"
                />
            </div>
        </div>

        <!-- BOTTOM: Game Log (Left) & Live Stats (Right) -->
        <div class="grid grid-cols-1 gap-4 xl:grid-cols-12">
            <div class="xl:col-span-5">
                <GameLogPanel
                    :plays="plays"
                    :team-a="teams.A"
                    :team-b="teams.B"
                    :can-modify="canRecordPlays"
                    @edit-play="handleEditPlay"
                    @void-play="
                        (p) => {
                            playToVoid = p;
                            voidReason = '';
                        }
                    "
                />
            </div>
            <div class="xl:col-span-7">
                <LiveStatisticsPanel
                    :statistics="statistics"
                    :shot-chart="shotChart"
                    :team-a="teams.A"
                    :team-b="teams.B"
                    :updating="processing || reloading"
                />
            </div>
        </div>

        <!-- Start Game Dialog -->
        <Dialog v-model:open="showStartDialog">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Start 3x3 Match</DialogTitle>
                    <DialogDescription>
                        Select the team with initial ball possession before
                        starting Period 1.
                    </DialogDescription>
                </DialogHeader>
                <div class="grid grid-cols-2 gap-2 py-2">
                    <Button
                        v-for="team in [teams.A, teams.B].filter(
                            (t): t is LiveGameTeam => t !== null,
                        )"
                        :key="team.id"
                        type="button"
                        :variant="
                            initialPossessionTeamId === team.id
                                ? 'default'
                                : 'outline'
                        "
                        @click="initialPossessionTeamId = team.id"
                    >
                        {{ team.name }}
                    </Button>
                </div>
                <DialogFooter>
                    <Button
                        variant="outline"
                        @click="showStartDialog = false"
                    >
                        Cancel
                    </Button>
                    <Button :disabled="processing" @click="handleStartGame">
                        Start Match & Clock
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- Finish Game Confirmation Dialog -->
        <Dialog v-model:open="showFinishDialog">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Finish Match?</DialogTitle>
                    <DialogDescription>
                        Current score is {{ teams.A?.name ?? 'Team A' }}
                        {{ teams.A?.finalScore ?? 0 }} –
                        {{ teams.B?.finalScore ?? 0 }}
                        {{ teams.B?.name ?? 'Team B' }}. Finishing locks play
                        recording and stops the clock.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button
                        variant="outline"
                        @click="showFinishDialog = false"
                    >
                        Continue Match
                    </Button>
                    <Button
                        variant="destructive"
                        :disabled="processing"
                        @click="handleFinishGame"
                    >
                        Confirm Finish
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- Void Play Confirmation Dialog -->
        <Dialog
            :open="playToVoid !== null"
            @update:open="
                (open) => {
                    if (!open) playToVoid = null;
                }
            "
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        Void Play #{{ playToVoid?.sequenceNumber }}
                    </DialogTitle>
                    <DialogDescription>
                        Soft-voiding recalculates scores, possession, and
                        statistics while preserving the audit trail. Please
                        provide a reason.
                    </DialogDescription>
                </DialogHeader>
                <div class="py-2">
                    <Label for="void-reason">Correction Reason</Label>
                    <Input
                        id="void-reason"
                        v-model="voidReason"
                        placeholder="e.g., Wrong player selected / duplicate entry"
                        class="mt-1.5"
                    />
                </div>
                <DialogFooter>
                    <Button variant="outline" @click="playToVoid = null">
                        Cancel
                    </Button>
                    <Button
                        variant="destructive"
                        :disabled="
                            processing || voidReason.trim().length < 2
                        "
                        @click="handleVoidPlay"
                    >
                        Confirm Void
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
