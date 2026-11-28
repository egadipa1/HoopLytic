<script setup lang="ts">
import { AlertTriangle, CheckCircle2, Clock, Trophy } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import type { LiveGameData, LiveGameOutcome, LiveGameTeam } from '@/types';

const props = defineProps<{
    game: LiveGameData;
    outcome: LiveGameOutcome;
    teamA: LiveGameTeam | null;
    teamB: LiveGameTeam | null;
    processing: boolean;
}>();

const emit = defineEmits<{
    (e: 'finish-game'): void;
    (e: 'start-overtime'): void;
}>();

const winnerTeamName = computed(() => {
    if (props.outcome.winner_side === 'A') {
        return props.teamA?.name ?? 'Team A';
    }

    if (props.outcome.winner_side === 'B') {
        return props.teamB?.name ?? 'Team B';
    }

    return null;
});

const showBanner = computed(() => {
    if (props.game.status === 'FINISHED') {
        return false;
    }

    return props.outcome.can_finish || props.outcome.requires_overtime;
});
</script>

<template>
    <div v-if="showBanner">
        <!-- Win Condition Reached -->
        <div
            v-if="outcome.can_finish"
            class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-emerald-500/40 bg-emerald-500/10 px-4 py-3 text-sm"
        >
            <div class="flex items-center gap-3">
                <Trophy
                    class="size-5 shrink-0 text-emerald-600 dark:text-emerald-400"
                />
                <div>
                    <p class="font-semibold text-foreground">
                        <template
                            v-if="outcome.status === 'OVERTIME_TARGET_REACHED'"
                        >
                            Kemenangan Overtime Tercapai!
                        </template>
                        <template
                            v-else-if="
                                outcome.status === 'REGULATION_TARGET_REACHED'
                            "
                        >
                            Target {{ game.targetScore }} Poin Tercapai!
                        </template>
                        <template v-else>
                            Waktu Reguler Berakhir — Pemenang Teridentifikasi
                        </template>
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ winnerTeamName }} unggul ({{ outcome.score_a }} -
                        {{ outcome.score_b }}). Konfirmasi untuk menyelesaikan
                        pertandingan.
                    </p>
                </div>
            </div>
            <Button
                size="sm"
                class="bg-emerald-600 text-white hover:bg-emerald-700"
                :disabled="processing"
                @click="emit('finish-game')"
            >
                <CheckCircle2 class="size-4" />
                Selesaikan Pertandingan
            </Button>
        </div>

        <!-- Overtime Required -->
        <div
            v-else-if="outcome.requires_overtime"
            class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-500/40 bg-amber-500/10 px-4 py-3 text-sm"
        >
            <div class="flex items-center gap-3">
                <Clock
                    class="size-5 shrink-0 text-amber-600 dark:text-amber-400"
                />
                <div>
                    <p class="font-semibold text-foreground">
                        Waktu Reguler Berakhir Imbang ({{ outcome.score_a }} -
                        {{ outcome.score_b }})
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Pertandingan berlanjut ke babak Overtime (target
                        {{ game.overtimeTargetPoints }} poin).
                    </p>
                </div>
            </div>
            <Button
                size="sm"
                variant="outline"
                class="border-amber-500/40 hover:bg-amber-500/15"
                :disabled="processing"
                @click="emit('start-overtime')"
            >
                <AlertTriangle class="size-4" />
                Mulai Babak Overtime
            </Button>
        </div>
    </div>
</template>
