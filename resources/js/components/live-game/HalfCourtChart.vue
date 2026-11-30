<script setup lang="ts">
import { Crosshair, Eraser } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';

export interface ShotMarker {
    id: number;
    x: number;
    y: number;
    made: boolean;
    shotValue: number | null;
    label?: string;
}

const props = defineProps<{
    selectedX: number | null;
    selectedY: number | null;
    shots: ShotMarker[];
    interactive: boolean;
}>();

const emit = defineEmits<{
    (e: 'select-coordinates', coords: { x: number; y: number }): void;
    (e: 'clear-coordinates'): void;
}>();

const svgRef = ref<SVGSVGElement | null>(null);

const selectedZoneLabel = computed(() => {
    if (props.selectedX === null || props.selectedY === null) {
        return null;
    }

    const dx = props.selectedX - 50;
    const dy = props.selectedY - 12;
    const distance = Math.sqrt(dx * dx + dy * dy);

    if (distance <= 16) {
        return 'Restricted / Paint Area';
    }

    if (distance <= 40 && props.selectedY <= 52) {
        return 'Mid-Range (Inside Arc)';
    }

    return '2-Point Perimeter (Outside Arc)';
});

function handleCourtClick(event: MouseEvent): void {
    if (!props.interactive || svgRef.value === null) {
        return;
    }

    const rect = svgRef.value.getBoundingClientRect();
    if (rect.width === 0 || rect.height === 0) {
        return;
    }

    const rawX = ((event.clientX - rect.left) / rect.width) * 100;
    const rawY = ((event.clientY - rect.top) / rect.height) * 100;

    const x = Math.round(Math.min(100, Math.max(0, rawX)) * 10) / 10;
    const y = Math.round(Math.min(100, Math.max(0, rawY)) * 10) / 10;

    emit('select-coordinates', { x, y });
}
</script>

<template>
    <div class="flex flex-col gap-3 rounded-xl border border-border bg-card p-3">
        <div class="flex items-center justify-between gap-2">
            <div>
                <h2
                    class="text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                >
                    3x3 Half Court
                </h2>
                <p class="text-[11px] text-muted-foreground">
                    <template v-if="interactive">
                        Click court to set shot location (X/Y 0–100)
                    </template>
                    <template v-else>
                        Close overlay or resume match to mark shot location
                    </template>
                </p>
            </div>
            <Button
                v-if="selectedX !== null && selectedY !== null"
                variant="ghost"
                size="sm"
                class="h-7 px-2 text-xs"
                @click="emit('clear-coordinates')"
            >
                <Eraser class="size-3.5" />
                Clear Point
            </Button>
        </div>

        <!-- FIBA 3x3 Half Court SVG (Normalized 0-100 coordinate space) -->
        <div
            class="relative overflow-hidden rounded-lg border border-border bg-amber-50/60 dark:bg-zinc-900"
        >
            <svg
                ref="svgRef"
                viewBox="0 0 100 92"
                class="block w-full select-none"
                :class="interactive ? 'cursor-crosshair' : 'cursor-default'"
                @click="handleCourtClick"
            >
                <!-- Court Floor -->
                <rect
                    x="0"
                    y="0"
                    width="100"
                    height="92"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="0.6"
                    class="text-border"
                />

                <!-- Key / Paint Area -->
                <rect
                    x="34"
                    y="0"
                    width="32"
                    height="36"
                    fill="currentColor"
                    fill-opacity="0.06"
                    stroke="currentColor"
                    stroke-width="0.5"
                    class="text-muted-foreground"
                />

                <!-- Free Throw Circle -->
                <path
                    d="M 38 36 A 12 12 0 0 0 62 36"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="0.5"
                    class="text-muted-foreground"
                />

                <!-- Restricted Area Arc -->
                <path
                    d="M 42 12 A 8 8 0 0 0 58 12"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="0.5"
                    class="text-muted-foreground"
                />

                <!-- 2-Point Arc (FIBA 3x3) -->
                <path
                    d="M 8 0 L 8 16 A 42 42 0 0 0 92 16 L 92 0"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="0.7"
                    class="text-foreground/70"
                />

                <!-- Backboard & Hoop -->
                <line
                    x1="43"
                    y1="7"
                    x2="57"
                    y2="7"
                    stroke="currentColor"
                    stroke-width="0.9"
                    class="text-foreground"
                />
                <circle
                    cx="50"
                    cy="12"
                    r="2.2"
                    fill="none"
                    stroke="#ea580c"
                    stroke-width="0.8"
                />

                <!-- Existing Shot Markers -->
                <g v-for="shot in shots" :key="shot.id">
                    <circle
                        :cx="shot.x"
                        :cy="shot.y * 0.92"
                        r="2.1"
                        :fill="shot.made ? '#10b981' : '#ef4444'"
                        fill-opacity="0.85"
                        stroke="#ffffff"
                        stroke-width="0.5"
                    >
                        <title v-if="shot.label">{{ shot.label }}</title>
                    </circle>
                </g>

                <!-- Active Selected Coordinate Marker -->
                <g
                    v-if="selectedX !== null && selectedY !== null"
                    class="pointer-events-none"
                >
                    <circle
                        :cx="selectedX"
                        :cy="selectedY * 0.92"
                        r="3.4"
                        fill="none"
                        stroke="#2563eb"
                        stroke-width="0.8"
                    />
                    <circle
                        :cx="selectedX"
                        :cy="selectedY * 0.92"
                        r="1.4"
                        fill="#2563eb"
                    />
                </g>
            </svg>
        </div>

        <div
            class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-muted-foreground"
        >
            <div class="flex items-center gap-3">
                <span class="flex items-center gap-1">
                    <span class="inline-block size-2.5 rounded-full bg-emerald-500" />
                    Made ({{ shots.filter((s) => s.made).length }})
                </span>
                <span class="flex items-center gap-1">
                    <span class="inline-block size-2.5 rounded-full bg-red-500" />
                    Missed ({{ shots.filter((s) => !s.made).length }})
                </span>
            </div>
            <div
                v-if="selectedX !== null && selectedY !== null"
                class="flex items-center gap-1 font-medium text-foreground"
            >
                <Crosshair class="size-3 text-primary" />
                <span>({{ selectedX }}, {{ selectedY }})</span>
                <span v-if="selectedZoneLabel" class="text-muted-foreground">
                    • {{ selectedZoneLabel }}
                </span>
            </div>
        </div>
    </div>
</template>
