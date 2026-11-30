<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { home } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <div
        class="grid min-h-svh bg-background lg:grid-cols-2"
    >
        <!-- Left Basketball & Analytics Brand Panel -->
        <div
            class="relative hidden flex-col justify-between overflow-hidden bg-slate-950 p-10 text-white lg:flex"
        >
            <!-- Subtle Half-Court SVG Background Motif -->
            <svg
                viewBox="0 0 600 500"
                class="pointer-events-none absolute -right-24 -bottom-16 h-[520px] w-[600px] text-orange-500/12"
                fill="none"
                aria-hidden="true"
            >
                <rect
                    x="40"
                    y="40"
                    width="520"
                    height="420"
                    rx="12"
                    stroke="currentColor"
                    stroke-width="3"
                />
                <path
                    d="M 100 40 V 180 A 200 200 0 0 0 500 180 V 40"
                    stroke="currentColor"
                    stroke-width="3"
                />
                <rect
                    x="210"
                    y="40"
                    width="180"
                    height="190"
                    stroke="currentColor"
                    stroke-width="3"
                />
                <circle
                    cx="300"
                    cy="230"
                    r="60"
                    stroke="currentColor"
                    stroke-width="3"
                />
                <circle
                    cx="300"
                    cy="92"
                    r="16"
                    stroke="currentColor"
                    stroke-width="3"
                />
                <line
                    x1="265"
                    y1="72"
                    x2="335"
                    y2="72"
                    stroke="currentColor"
                    stroke-width="4"
                />
            </svg>

            <div class="relative z-10 flex items-center justify-between">
                <Link
                    :href="home()"
                    class="flex items-center gap-3 font-semibold tracking-tight text-white"
                >
                    <div
                        class="flex size-10 items-center justify-center rounded-xl bg-orange-500 text-white shadow-lg shadow-orange-500/25"
                    >
                        <AppLogoIcon class="size-6 fill-current" />
                    </div>
                    <span class="text-xl font-bold">HoopLytic</span>
                </Link>
                <span
                    class="rounded-full border border-white/15 bg-white/5 px-3 py-1 text-xs font-medium text-slate-300"
                >
                    3x3 Match &amp; Shot Analytics
                </span>
            </div>

            <div class="relative z-10 my-auto max-w-md space-y-6">
                <p
                    class="text-xs font-semibold tracking-widest text-orange-400 uppercase"
                >
                    Court-Side Precision Platform
                </p>
                <h2 class="text-4xl leading-tight font-extrabold tracking-tight">
                    Every Possession. Every Detail. Every Statistic.
                </h2>
                <p class="text-base leading-relaxed text-slate-300">
                    Record live 3x3 basketball plays, map shot coordinates across
                    7 half-court zones, and generate formal match reports in real
                    time.
                </p>

                <div class="grid grid-cols-3 gap-3 pt-2">
                    <div
                        class="rounded-xl border border-white/10 bg-white/5 p-3"
                    >
                        <p class="text-lg font-bold text-orange-400">Live</p>
                        <p class="text-xs text-slate-300">
                            Play-by-Play Scorer
                        </p>
                    </div>
                    <div
                        class="rounded-xl border border-white/10 bg-white/5 p-3"
                    >
                        <p class="text-lg font-bold text-emerald-400">7-Zone</p>
                        <p class="text-xs text-slate-300">
                            Shot Heat Mapping
                        </p>
                    </div>
                    <div
                        class="rounded-xl border border-white/10 bg-white/5 p-3"
                    >
                        <p class="text-lg font-bold text-sky-400">Official</p>
                        <p class="text-xs text-slate-300">
                            Box Score &amp; CSV
                        </p>
                    </div>
                </div>
            </div>

            <p class="relative z-10 text-xs text-slate-400">
                HoopLytic &mdash; Basketball Operations &amp; Analytics Workspace
            </p>
        </div>

        <!-- Right Authentication Form Panel -->
        <div
            class="flex flex-col items-center justify-center p-6 md:p-10"
        >
            <div class="w-full max-w-sm">
                <div class="flex flex-col gap-8">
                    <div class="flex flex-col items-center gap-4">
                        <Link
                            :href="home()"
                            class="flex flex-col items-center gap-2 font-medium lg:hidden"
                        >
                            <div
                                class="mb-1 flex h-10 w-10 items-center justify-center rounded-xl bg-orange-500 text-white"
                            >
                                <AppLogoIcon class="size-6 fill-current" />
                            </div>
                            <span class="sr-only">{{ title }}</span>
                        </Link>
                        <div class="space-y-2 text-center">
                            <h1 class="text-2xl font-bold tracking-tight">
                                {{ title }}
                            </h1>
                            <p
                                class="text-center text-sm text-muted-foreground"
                            >
                                {{ description }}
                            </p>
                        </div>
                    </div>
                    <div
                        class="rounded-2xl border border-border bg-card p-6 shadow-xs"
                    >
                        <slot />
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
