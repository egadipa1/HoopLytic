<script setup lang="ts">
import { computed } from 'vue';
import type { ShotChartPoint, ShotZoneStats } from '@/types';

const props = withDefaults(
    defineProps<{
        zones: ShotZoneStats[];
        shots?: ShotChartPoint[];
        showShotMarkers?: boolean;
    }>(),
    {
        shots: () => [],
        showShotMarkers: true,
    },
);

const zoneMap = computed(() => {
    const map = new Map<string, ShotZoneStats>();
    for (const z of props.zones) {
        map.set(z.zone, z);
    }
    return map;
});

function getZone(name: string): ShotZoneStats {
    return (
        zoneMap.value.get(name) ?? {
            zone: name,
            fga: 0,
            fgm: 0,
            fg_pct: 0,
            points: 0,
            points_per_fga: 0,
        }
    );
}

function zoneFill(name: string): string {
    const z = getZone(name);
    if (z.fga === 0) {
        return 'rgba(148, 163, 184, 0.14)';
    }
    if (z.fg_pct >= 50) {
        return 'rgba(16, 185, 129, 0.34)';
    }
    if (z.fg_pct >= 35) {
        return 'rgba(245, 158, 11, 0.32)';
    }

    return 'rgba(239, 68, 68, 0.28)';
}

function formatZonePct(name: string): string {
    const z = getZone(name);
    if (z.fga === 0) {
        return '—';
    }

    return `${Math.round(z.fg_pct)}%`;
}

function formatZoneFraction(name: string): string {
    const z = getZone(name);

    return `${z.fgm}/${z.fga}`;
}
</script>

<template>
    <div class="flex flex-col gap-3">
        <div
            class="relative overflow-hidden rounded-xl border border-border bg-card p-2"
        >
            <svg
                viewBox="0 0 100 92"
                class="block w-full select-none"
                role="img"
                aria-label="Shot Zone Performance Half Court"
            >
                <defs>
                    <!-- Clip inside 2-point arc -->
                    <clipPath id="inside-two-pt-arc">
                        <path
                            d="M 8 0 L 8 16 A 42 42 0 0 0 92 16 L 92 0 Z"
                        />
                    </clipPath>
                    <!-- Mask excluding restricted area & paint -->
                    <mask id="mid-range-mask">
                        <rect x="0" y="0" width="100" height="92" fill="white" />
                        <rect x="34" y="0" width="32" height="36" fill="black" />
                    </mask>
                    <!-- Mask excluding 2-point arc (for Beyond Arc) -->
                    <mask id="beyond-arc-mask">
                        <rect x="0" y="0" width="100" height="92" fill="white" />
                        <path
                            d="M 8 0 L 8 16 A 42 42 0 0 0 92 16 L 92 0 Z"
                            fill="black"
                        />
                    </mask>
                    <!-- Mask excluding Restricted Area circle inside Paint -->
                    <mask id="paint-mask">
                        <rect x="34" y="0" width="32" height="36" fill="white" />
                        <circle cx="50" cy="12" r="12.5" fill="black" />
                    </mask>
                </defs>

                <!-- 7. Beyond Arc -->
                <rect
                    x="0"
                    y="0"
                    width="100"
                    height="92"
                    :fill="zoneFill('Beyond Arc')"
                    mask="url(#beyond-arc-mask)"
                />

                <!-- 4. Left Wing (x < 36, inside 2PT arc, outside paint) -->
                <rect
                    x="0"
                    y="0"
                    width="36"
                    height="92"
                    :fill="zoneFill('Left Wing')"
                    clip-path="url(#inside-two-pt-arc)"
                    mask="url(#mid-range-mask)"
                />

                <!-- 5. Right Wing (x > 64, inside 2PT arc, outside paint) -->
                <rect
                    x="64"
                    y="0"
                    width="36"
                    height="92"
                    :fill="zoneFill('Right Wing')"
                    clip-path="url(#inside-two-pt-arc)"
                    mask="url(#mid-range-mask)"
                />

                <!-- 6. Top of Key (36 <= x <= 64, inside 2PT arc, outside paint) -->
                <rect
                    x="36"
                    y="0"
                    width="28"
                    height="92"
                    :fill="zoneFill('Top of Key')"
                    clip-path="url(#inside-two-pt-arc)"
                    mask="url(#mid-range-mask)"
                />

                <!-- 2. Left Paint -->
                <rect
                    x="34"
                    y="0"
                    width="16"
                    height="36"
                    :fill="zoneFill('Left Paint')"
                    mask="url(#paint-mask)"
                />

                <!-- 3. Right Paint -->
                <rect
                    x="50"
                    y="0"
                    width="16"
                    height="36"
                    :fill="zoneFill('Right Paint')"
                    mask="url(#paint-mask)"
                />

                <!-- 1. Restricted Area -->
                <circle
                    cx="50"
                    cy="12"
                    r="12.5"
                    :fill="zoneFill('Restricted Area')"
                />

                <!-- Court Markings -->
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
                <rect
                    x="34"
                    y="0"
                    width="32"
                    height="36"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="0.55"
                    class="text-foreground/60"
                />
                <line
                    x1="50"
                    y1="24.5"
                    x2="50"
                    y2="36"
                    stroke="currentColor"
                    stroke-width="0.35"
                    stroke-dasharray="1.5 1.5"
                    class="text-foreground/40"
                />
                <circle
                    cx="50"
                    cy="12"
                    r="12.5"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="0.45"
                    stroke-dasharray="1.5 1.5"
                    class="text-foreground/50"
                />
                <path
                    d="M 8 0 L 8 16 A 42 42 0 0 0 92 16 L 92 0"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="0.7"
                    class="text-foreground/80"
                />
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

                <!-- Optional Individual Shot Markers -->
                <g v-if="showShotMarkers">
                    <circle
                        v-for="shot in shots"
                        :key="shot.id"
                        :cx="shot.court_x"
                        :cy="shot.court_y * 0.92"
                        r="1.4"
                        :fill="shot.made ? '#10b981' : '#ef4444'"
                        fill-opacity="0.8"
                        stroke="#ffffff"
                        stroke-width="0.3"
                    >
                        <title>
                            {{ shot.player_name }} • {{ shot.result }} ({{
                                shot.shot_value
                            }}PT) • {{ shot.zone }}
                        </title>
                    </circle>
                </g>

                <!-- Zone Labels (FG% + FGM/FGA) -->
                <g
                    v-for="label in [
                        { zone: 'Restricted Area', x: 50, y: 18 },
                        { zone: 'Left Paint', x: 40, y: 29 },
                        { zone: 'Right Paint', x: 60, y: 29 },
                        { zone: 'Left Wing', x: 21, y: 27 },
                        { zone: 'Right Wing', x: 79, y: 27 },
                        { zone: 'Top of Key', x: 50, y: 47 },
                        { zone: 'Beyond Arc', x: 50, y: 74 },
                    ]"
                    :key="label.zone"
                    class="pointer-events-none"
                >
                    <rect
                        :x="label.x - 8.5"
                        :y="label.y - 4.3"
                        width="17"
                        height="8.4"
                        rx="1.5"
                        fill="rgba(255,255,255,0.88)"
                        stroke="rgba(15,23,42,0.16)"
                        stroke-width="0.3"
                    />
                    <text
                        :x="label.x"
                        :y="label.y - 0.5"
                        text-anchor="middle"
                        font-size="3.1"
                        font-weight="700"
                        fill="#0f172a"
                    >
                        {{ formatZonePct(label.zone) }}
                    </text>
                    <text
                        :x="label.x"
                        :y="label.y + 2.8"
                        text-anchor="middle"
                        font-size="2.4"
                        font-weight="600"
                        fill="#475569"
                    >
                        {{ formatZoneFraction(label.zone) }}
                    </text>
                </g>
            </svg>
        </div>

        <!-- Heat-map & Marker Legend -->
        <div
            class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-muted-foreground"
        >
            <div class="flex flex-wrap items-center gap-3">
                <span class="inline-flex items-center gap-1">
                    <span
                        class="inline-block size-3 rounded border border-border"
                        style="background: rgba(148, 163, 184, 0.25)"
                    />
                    No Shots
                </span>
                <span class="inline-flex items-center gap-1">
                    <span
                        class="inline-block size-3 rounded border border-border"
                        style="background: rgba(239, 68, 68, 0.35)"
                    />
                    &lt; 35%
                </span>
                <span class="inline-flex items-center gap-1">
                    <span
                        class="inline-block size-3 rounded border border-border"
                        style="background: rgba(245, 158, 11, 0.4)"
                    />
                    35% – 49%
                </span>
                <span class="inline-flex items-center gap-1">
                    <span
                        class="inline-block size-3 rounded border border-border"
                        style="background: rgba(16, 185, 129, 0.4)"
                    />
                    ≥ 50%
                </span>
            </div>

            <div v-if="showShotMarkers" class="flex items-center gap-3">
                <span class="inline-flex items-center gap-1">
                    <span class="inline-block size-2.5 rounded-full bg-emerald-500" />
                    Made
                </span>
                <span class="inline-flex items-center gap-1">
                    <span class="inline-block size-2.5 rounded-full bg-red-500" />
                    Missed
                </span>
            </div>
        </div>
    </div>
</template>
