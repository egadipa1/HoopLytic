<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Clock, MapPin } from '@lucide/vue';
import { computed } from 'vue';
import { Badge } from '@/components/ui/badge';
import { live } from '@/routes/games';
import type { DashboardGameSummary } from '@/types';

const props = defineProps<{
    game: DashboardGameSummary;
}>();

const formattedClock = computed(() => {
    const total = Math.max(0, props.game.clockRemainingSeconds);
    const minutes = Math.floor(total / 60);
    const seconds = total % 60;

    return `${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;
});

const periodLabel = computed(() =>
    props.game.isOvertime
        ? `OT${Math.max(1, props.game.currentPeriodNumber - 1)}`
        : `P${props.game.currentPeriodNumber}`,
);

const statusVariant = computed<
    'default' | 'secondary' | 'destructive' | 'outline'
>(() => {
    switch (props.game.status) {
        case 'LIVE':
            return 'default';
        case 'PAUSED':
            return 'secondary';
        case 'FINISHED':
            return 'outline';
        default:
            return 'secondary';
    }
});

const statusClass = computed(() => {
    switch (props.game.status) {
        case 'LIVE':
            return 'bg-emerald-600 text-white hover:bg-emerald-600';
        case 'PAUSED':
            return 'bg-amber-500/15 text-amber-700 dark:text-amber-300 border-amber-500/30';
        case 'FINISHED':
            return 'text-muted-foreground';
        default:
            return '';
    }
});
</script>

<template>
    <Link
        :href="live({ game: game.id })"
        class="flex flex-col gap-3 rounded-xl border border-border bg-card p-4 transition-colors hover:border-foreground/20"
    >
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2 text-xs text-muted-foreground">
                <span class="font-medium text-foreground">
                    {{
                        game.competitionName ||
                        (game.gameMode === 'TOURNAMENT'
                            ? 'Tournament Match'
                            : 'Regular Match')
                    }}
                </span>
                <span v-if="game.gameNumber">• #{{ game.gameNumber }}</span>
            </div>
            <div class="flex items-center gap-2">
                <Badge variant="outline" class="text-[11px]">
                    {{ game.gameMode }}
                </Badge>
                <Badge
                    :variant="statusVariant"
                    :class="statusClass"
                    class="text-[11px]"
                >
                    <span
                        v-if="game.status === 'LIVE'"
                        class="mr-1 inline-block size-1.5 rounded-full bg-white"
                    />
                    {{ game.status }}
                </Badge>
            </div>
        </div>

        <div class="grid grid-cols-[1fr_auto_1fr] items-center gap-3">
            <div class="flex min-w-0 items-center gap-2.5">
                <span
                    class="size-3 shrink-0 rounded-full border border-black/10 dark:border-white/20"
                    :style="{
                        backgroundColor: game.teamA?.color || '#1E40AF',
                    }"
                />
                <div class="min-w-0">
                    <p class="truncate text-sm font-semibold text-foreground">
                        {{ game.teamA?.name || 'Team A' }}
                    </p>
                    <p
                        v-if="game.teamA?.shortName"
                        class="text-[11px] font-medium text-muted-foreground uppercase"
                    >
                        {{ game.teamA.shortName }}
                    </p>
                </div>
            </div>

            <div class="flex flex-col items-center gap-0.5 px-2">
                <div
                    class="flex items-baseline gap-2 text-xl font-bold tracking-tight text-foreground tabular-nums"
                >
                    <span>{{ game.teamA?.score ?? 0 }}</span>
                    <span class="text-sm font-normal text-muted-foreground"
                        >-</span
                    >
                    <span>{{ game.teamB?.score ?? 0 }}</span>
                </div>
                <div
                    v-if="game.status === 'LIVE' || game.status === 'PAUSED'"
                    class="flex items-center gap-1 text-[11px] font-medium text-muted-foreground tabular-nums"
                >
                    <Clock class="size-3" />
                    <span>{{ periodLabel }}</span>
                    <span>•</span>
                    <span>{{ formattedClock }}</span>
                </div>
            </div>

            <div class="flex min-w-0 items-center justify-end gap-2.5 text-right">
                <div class="min-w-0">
                    <p class="truncate text-sm font-semibold text-foreground">
                        {{ game.teamB?.name || 'Team B' }}
                    </p>
                    <p
                        v-if="game.teamB?.shortName"
                        class="text-[11px] font-medium text-muted-foreground uppercase"
                    >
                        {{ game.teamB.shortName }}
                    </p>
                </div>
                <span
                    class="size-3 shrink-0 rounded-full border border-black/10 dark:border-white/20"
                    :style="{
                        backgroundColor: game.teamB?.color || '#DC2626',
                    }"
                />
            </div>
        </div>

        <div
            v-if="game.venue || game.court"
            class="flex items-center gap-1.5 text-xs text-muted-foreground"
        >
            <MapPin class="size-3.5 shrink-0" />
            <span class="truncate">
                {{ [game.venue, game.court].filter(Boolean).join(' • ') }}
            </span>
        </div>
    </Link>
</template>
