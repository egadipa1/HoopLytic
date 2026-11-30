<script setup lang="ts">
import { Radio, Star, User } from '@lucide/vue';
import { Badge } from '@/components/ui/badge';
import { getPlayerPanelEligibility } from '@/lib/liveGameEligibility';
import type {
    LiveGamePlayer,
    LiveGameTeam,
    PrimaryActionType,
} from '@/types';

const props = defineProps<{
    teamA: LiveGameTeam | null;
    teamB: LiveGameTeam | null;
    selectedPlayerId: number | null;
    possessionGameTeamId: number | null;
    activeAction: PrimaryActionType | null;
    activeSubtype: string;
    disabled: boolean;
}>();

const emit = defineEmits<{
    (e: 'select-player', player: LiveGamePlayer): void;
    (e: 'clear-player'): void;
}>();

function playerEligibility(player: LiveGamePlayer) {
    if (props.disabled) {
        return {
            enabled: false,
            reason: 'Pertandingan harus LIVE atau PAUSED untuk memilih pemain.',
        };
    }

    return getPlayerPanelEligibility(
        player,
        props.activeAction,
        props.activeSubtype,
        props.possessionGameTeamId,
        props.teamA,
        props.teamB,
    );
}
</script>

<template>
    <div class="flex flex-col gap-3 rounded-xl border border-border bg-card p-3">
        <div class="flex items-center justify-between">
            <h2
                class="text-xs font-semibold tracking-wider text-muted-foreground uppercase"
            >
                Players
            </h2>
            <button
                v-if="selectedPlayerId !== null"
                type="button"
                class="text-xs font-medium text-muted-foreground hover:text-foreground"
                @click="emit('clear-player')"
            >
                Clear
            </button>
        </div>

        <div class="flex flex-col gap-4">
            <div
                v-for="team in [teamA, teamB].filter((t): t is LiveGameTeam => t !== null)"
                :key="team.id"
                class="flex flex-col gap-1.5"
            >
                <div class="flex items-center justify-between gap-2 px-1">
                    <div class="flex min-w-0 items-center gap-2">
                        <span
                            class="size-2.5 shrink-0 rounded-full"
                            :style="{ backgroundColor: team.primaryColor }"
                        />
                        <span class="truncate text-xs font-bold text-foreground">
                            {{ team.name }}
                        </span>
                        <span class="text-[11px] text-muted-foreground">
                            ({{ team.side }})
                        </span>
                    </div>
                    <Badge
                        v-if="possessionGameTeamId === team.id"
                        variant="default"
                        class="h-5 gap-1 px-1.5 text-[10px]"
                    >
                        <Radio class="size-2.5" />
                        OFFENSE
                    </Badge>
                </div>

                <div class="grid grid-cols-1 gap-1.5 sm:grid-cols-2 md:grid-cols-1">
                    <button
                        v-for="player in team.players"
                        :key="player.id"
                        type="button"
                        :disabled="!playerEligibility(player).enabled"
                        :title="playerEligibility(player).reason ?? undefined"
                        class="flex flex-col gap-0.5 rounded-lg border px-2.5 py-2 text-left transition-all disabled:cursor-not-allowed disabled:opacity-45"
                        :class="
                            selectedPlayerId === player.id
                                ? 'border-primary bg-primary/10 ring-1 ring-primary'
                                : 'border-border bg-background hover:border-foreground/30'
                        "
                        @click="emit('select-player', player)"
                    >
                        <div class="flex w-full items-center justify-between gap-2">
                            <div class="flex min-w-0 items-center gap-2">
                                <span
                                    class="flex size-7 shrink-0 items-center justify-center rounded-md text-xs font-bold text-white"
                                    :style="{
                                        backgroundColor: team.primaryColor,
                                    }"
                                >
                                    {{
                                        player.jerseyNumber !== null
                                            ? `#${player.jerseyNumber}`
                                            : '•'
                                    }}
                                </span>
                                <div class="min-w-0">
                                    <p
                                        class="truncate text-sm font-medium text-foreground"
                                    >
                                        {{ player.name }}
                                    </p>
                                    <p
                                        v-if="player.position"
                                        class="text-[11px] text-muted-foreground"
                                    >
                                        {{ player.position }}
                                    </p>
                                </div>
                            </div>

                            <div class="flex shrink-0 items-center gap-1">
                                <Badge
                                    v-if="player.isStarter"
                                    variant="secondary"
                                    class="h-5 px-1.5 text-[10px]"
                                    title="Starter"
                                >
                                    S
                                </Badge>
                                <Badge
                                    v-if="player.isCaptain"
                                    variant="outline"
                                    class="h-5 gap-0.5 px-1.5 text-[10px]"
                                    title="Captain"
                                >
                                    <Star class="size-2.5" />C
                                </Badge>
                            </div>
                        </div>

                        <p
                            v-if="
                                !playerEligibility(player).enabled &&
                                playerEligibility(player).reason &&
                                !disabled
                            "
                            class="text-[10px] text-muted-foreground"
                        >
                            {{ playerEligibility(player).reason }}
                        </p>
                    </button>

                    <div
                        v-if="team.players.length === 0"
                        class="flex items-center gap-2 rounded-lg border border-dashed border-border px-3 py-2 text-xs text-muted-foreground"
                    >
                        <User class="size-3.5" />
                        No players in roster
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
