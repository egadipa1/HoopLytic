<script setup lang="ts">
import { Edit2, History, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import type {
    LiveGameEvent,
    LiveGamePlay,
    LiveGamePlayer,
    LiveGameTeam,
} from '@/types';

const props = defineProps<{
    plays: LiveGamePlay[];
    teamA: LiveGameTeam | null;
    teamB: LiveGameTeam | null;
    canModify: boolean;
}>();

const emit = defineEmits<{
    (e: 'edit-play', play: LiveGamePlay): void;
    (e: 'void-play', play: LiveGamePlay): void;
}>();

const showVoidedPlays = ref(false);
const showCorrectionHistoryByPlay = ref<Record<number, boolean>>({});

const teamsById = computed(() => {
    const map = new Map<number, LiveGameTeam>();
    if (props.teamA) {
        map.set(props.teamA.id, props.teamA);
    }
    if (props.teamB) {
        map.set(props.teamB.id, props.teamB);
    }
    return map;
});

const playersById = computed(() => {
    const map = new Map<number, LiveGamePlayer>();
    for (const team of [props.teamA, props.teamB]) {
        if (!team) {
            continue;
        }
        for (const player of team.players) {
            map.set(player.id, player);
        }
    }
    return map;
});

const visiblePlays = computed(() => {
    if (showVoidedPlays.value) {
        return props.plays;
    }

    return props.plays.filter((p) => p.voidedAt === null);
});

function formatClock(seconds: number): string {
    const safe = Math.max(0, seconds);
    const mins = Math.floor(safe / 60);
    const secs = safe % 60;

    return `${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
}

function formatPlayerLabel(playerId: number | null): string {
    if (playerId === null) {
        return 'Team';
    }

    const player = playersById.value.get(playerId);
    if (!player) {
        return 'Player';
    }

    return player.jerseyNumber !== null
        ? `#${player.jerseyNumber} ${player.name}`
        : player.name;
}

function formatTeamLabel(teamId: number | null): string {
    if (teamId === null) {
        return '';
    }

    const team = teamsById.value.get(teamId);
    return team?.shortName || team?.name || '';
}

function formatEventTitle(event: LiveGameEvent): string {
    if (event.eventRole === 'PRIMARY') {
        const type = event.eventType ?? '';
        const pts =
            event.pointsAwarded > 0 ? ` (+${event.pointsAwarded})` : '';
        const sub = event.eventSubtype ? ` • ${event.eventSubtype}` : '';
        return `${type}${pts}${sub}`;
    }

    return `${event.eventRole}: ${event.eventSubtype ?? ''}`;
}

function activeEvents(play: LiveGamePlay): LiveGameEvent[] {
    if (play.voidedAt !== null) {
        return play.events;
    }

    return play.events.filter((e) => e.voidedAt === null);
}

function voidedHistoryEvents(play: LiveGamePlay): LiveGameEvent[] {
    if (play.voidedAt !== null) {
        return [];
    }

    return play.events.filter((e) => e.voidedAt !== null);
}

function toggleHistory(playId: number): void {
    showCorrectionHistoryByPlay.value[playId] =
        !showCorrectionHistoryByPlay.value[playId];
}
</script>

<template>
    <div class="flex flex-col gap-3 rounded-xl border border-border bg-card p-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2">
                <h2
                    class="text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                >
                    Game Log (Play-by-Play)
                </h2>
                <Badge variant="secondary" class="text-[11px]">
                    {{ visiblePlays.length }}
                </Badge>
            </div>
            <button
                type="button"
                class="text-xs font-medium text-muted-foreground hover:text-foreground"
                @click="showVoidedPlays = !showVoidedPlays"
            >
                {{ showVoidedPlays ? 'Hide Voided Plays' : 'Show Voided Plays' }}
            </button>
        </div>

        <div
            v-if="visiblePlays.length === 0"
            class="rounded-lg border border-dashed border-border py-8 text-center text-xs text-muted-foreground"
        >
            No plays recorded yet.
        </div>

        <div v-else class="flex max-h-96 flex-col gap-2 overflow-y-auto pr-1">
            <div
                v-for="play in visiblePlays"
                :key="play.id"
                class="rounded-lg border p-2.5 text-sm transition-colors"
                :class="
                    play.voidedAt !== null
                        ? 'border-dashed border-border/60 bg-muted/30 opacity-70'
                        : 'border-border bg-background'
                "
            >
                <div class="flex items-start justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-2 text-xs">
                        <Badge variant="outline" class="font-mono text-[11px]">
                            {{
                                play.periodType === 'OVERTIME'
                                    ? `OT${Math.max(1, play.periodNumber - 1)}`
                                    : `P${play.periodNumber}`
                            }}
                            • {{ formatClock(play.clockSeconds) }}
                        </Badge>
                        <span class="font-semibold text-muted-foreground">
                            #{{ play.sequenceNumber }}
                        </span>
                        <span
                            class="rounded bg-muted px-1.5 py-0.5 font-mono text-[11px] font-semibold"
                        >
                            {{ play.scoreTeamAAfter }} - {{ play.scoreTeamBAfter }}
                        </span>
                        <Badge
                            v-if="play.voidedAt !== null"
                            variant="destructive"
                            class="text-[10px]"
                        >
                            VOIDED
                        </Badge>
                    </div>

                    <div
                        v-if="canModify && play.voidedAt === null"
                        class="flex shrink-0 items-center gap-1"
                    >
                        <Button
                            v-if="voidedHistoryEvents(play).length > 0"
                            variant="ghost"
                            size="sm"
                            class="h-6 px-1.5 text-[11px] text-muted-foreground"
                            title="Show correction history"
                            @click="toggleHistory(play.id)"
                        >
                            <History class="size-3" />
                            {{ voidedHistoryEvents(play).length }}
                        </Button>
                        <Button
                            variant="ghost"
                            size="sm"
                            class="h-6 px-2 text-xs"
                            @click="emit('edit-play', play)"
                        >
                            <Edit2 class="size-3" />
                            Edit
                        </Button>
                        <Button
                            variant="ghost"
                            size="sm"
                            class="h-6 px-2 text-xs text-destructive hover:text-destructive"
                            @click="emit('void-play', play)"
                        >
                            <Trash2 class="size-3" />
                            Void
                        </Button>
                    </div>
                </div>

                <!-- Active Events inside Play -->
                <div class="mt-2 flex flex-col gap-1">
                    <div
                        v-for="ev in activeEvents(play)"
                        :key="ev.id"
                        class="flex flex-wrap items-center gap-1.5 text-xs"
                        :class="
                            ev.eventRole === 'PRIMARY'
                                ? 'font-semibold text-foreground'
                                : 'ml-3 border-l-2 border-border pl-2 text-muted-foreground'
                        "
                    >
                        <span>
                            {{ formatPlayerLabel(ev.gamePlayerId) }}
                        </span>
                        <span
                            v-if="formatTeamLabel(ev.gameTeamId)"
                            class="text-[11px] text-muted-foreground"
                        >
                            ({{ formatTeamLabel(ev.gameTeamId) }})
                        </span>
                        <span>— {{ formatEventTitle(ev) }}</span>
                    </div>
                </div>

                <p
                    v-if="play.correctionReason"
                    class="mt-1.5 text-[11px] text-muted-foreground italic"
                >
                    Note: {{ play.correctionReason }}
                </p>

                <!-- Preserved Correction History -->
                <div
                    v-if="
                        showCorrectionHistoryByPlay[play.id] &&
                        voidedHistoryEvents(play).length > 0
                    "
                    class="mt-2 rounded border border-dashed border-border bg-muted/40 p-2 text-[11px] text-muted-foreground"
                >
                    <p class="font-semibold">Previous Event History:</p>
                    <div
                        v-for="oldEv in voidedHistoryEvents(play)"
                        :key="oldEv.id"
                        class="mt-0.5 line-through"
                    >
                        {{ formatPlayerLabel(oldEv.gamePlayerId) }} —
                        {{ formatEventTitle(oldEv) }}
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
