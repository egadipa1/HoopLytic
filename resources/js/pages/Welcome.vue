<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    Activity,
    ArrowRight,
    BarChart3,
    Download,
    FileText,
    Layers,
    Target,
    Trophy,
} from '@lucide/vue';
import { computed } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { Button } from '@/components/ui/button';
import { dashboard, login, register } from '@/routes';

withDefaults(
    defineProps<{
        canRegister?: boolean;
    }>(),
    {
        canRegister: true,
    },
);

const page = usePage();

const dashboardUrl = computed(() =>
    page.props.currentTeam ? dashboard(page.props.currentTeam.slug).url : '/',
);

const features = [
    {
        icon: Activity,
        title: 'Live Play-by-Play Scoring',
        description:
            'Contextual court-side scorer console with possession tracking, lineup management, fouls, and instant play editing or voiding.',
    },
    {
        icon: Target,
        title: '7-Zone Shot Chart & Heat Map',
        description:
            'Click-to-plot shot coordinates mapped automatically across Restricted Area, Paint, Wings, Top of Key, and Beyond Arc.',
    },
    {
        icon: FileText,
        title: 'Official Match Statistics Report',
        description:
            'Formal A4-ready match sheet featuring 18-column team and player box scores, scoring breakdowns, and game performance metrics.',
    },
    {
        icon: Layers,
        title: 'Multi-Game Shot Zone Aggregation',
        description:
            'Combine shot charts across multiple matches in a workspace and filter by Team A, Team B, individual player, or period.',
    },
    {
        icon: Trophy,
        title: 'Tournament & Workspace Organization',
        description:
            'Separate event workspaces with dedicated regular matches, tournament brackets, registered teams, and player rosters.',
    },
    {
        icon: Download,
        title: 'Print & CSV Analytics Export',
        description:
            'Export team totals, player box scores, zone efficiencies, and raw coordinate shot logs with jersey numbers to CSV.',
    },
];
</script>

<template>
    <div class="min-h-screen bg-background text-foreground">
        <Head title="HoopLytic — 3x3 Basketball Analytics & Live Scoring" />

        <!-- Top Navigation -->
        <header
            class="sticky top-0 z-40 border-b border-border/80 bg-background/90 backdrop-blur-md"
        >
            <div
                class="mx-auto flex h-16 max-w-6xl items-center justify-between px-4 sm:px-6"
            >
                <div class="flex items-center gap-3">
                    <div
                        class="flex size-9 items-center justify-center rounded-xl bg-orange-500 text-white shadow-sm"
                    >
                        <AppLogoIcon class="size-5 fill-current" />
                    </div>
                    <span class="text-lg font-extrabold tracking-tight">
                        HoopLytic
                    </span>
                </div>

                <nav class="hidden items-center gap-6 text-sm font-medium md:flex">
                    <a
                        href="#features"
                        class="text-muted-foreground transition-colors hover:text-foreground"
                    >
                        Features
                    </a>
                    <a
                        href="#previews"
                        class="text-muted-foreground transition-colors hover:text-foreground"
                    >
                        Product Preview
                    </a>
                </nav>

                <div class="flex items-center gap-2.5">
                    <Button v-if="$page.props.auth.user" as-child>
                        <Link :href="dashboardUrl">
                            Go to Dashboard
                            <ArrowRight class="size-4" />
                        </Link>
                    </Button>
                    <template v-else>
                        <Button variant="ghost" as-child>
                            <Link :href="login()">Log in</Link>
                        </Button>
                        <Button v-if="canRegister" as-child>
                            <Link :href="register()">Get Started</Link>
                        </Button>
                    </template>
                </div>
            </div>
        </header>

        <!-- Hero Section -->
        <section
            class="relative overflow-hidden border-b border-border bg-gradient-to-b from-slate-950 via-slate-900 to-slate-950 py-20 text-white sm:py-28"
        >
            <div
                class="mx-auto grid max-w-6xl grid-cols-1 items-center gap-12 px-4 sm:px-6 lg:grid-cols-12"
            >
                <div class="space-y-6 lg:col-span-7">
                    <span
                        class="inline-flex items-center gap-2 rounded-full border border-orange-500/30 bg-orange-500/10 px-3.5 py-1 text-xs font-semibold tracking-wide text-orange-300 uppercase"
                    >
                        <BarChart3 class="size-3.5" />
                        3x3 Basketball Match &amp; Shot Analytics
                    </span>

                    <h1
                        class="text-4xl leading-tight font-extrabold tracking-tight sm:text-5xl lg:text-6xl"
                    >
                        Every Possession. Every Detail. Every Statistic.
                    </h1>

                    <p class="max-w-xl text-base leading-relaxed text-slate-300 sm:text-lg">
                        HoopLytic equips basketball organizers, statisticians, and
                        coaches with a court-side live scorer, 7-zone shot heat
                        maps, and print-ready official match reports.
                    </p>

                    <div class="flex flex-wrap items-center gap-3 pt-2">
                        <Button
                            v-if="$page.props.auth.user"
                            size="lg"
                            class="bg-orange-500 text-white hover:bg-orange-600"
                            as-child
                        >
                            <Link :href="dashboardUrl">
                                Open Workspace Dashboard
                                <ArrowRight class="size-4" />
                            </Link>
                        </Button>
                        <template v-else>
                            <Button
                                v-if="canRegister"
                                size="lg"
                                class="bg-orange-500 text-white hover:bg-orange-600"
                                as-child
                            >
                                <Link :href="register()">
                                    Create Workspace Account
                                    <ArrowRight class="size-4" />
                                </Link>
                            </Button>
                            <Button
                                size="lg"
                                variant="outline"
                                class="border-white/20 bg-white/5 text-white hover:bg-white/10"
                                as-child
                            >
                                <Link :href="login()">Sign In to Scorer</Link>
                            </Button>
                        </template>
                    </div>
                </div>

                <!-- Illustrative Hero UI Preview -->
                <div class="lg:col-span-5">
                    <div
                        class="rounded-2xl border border-white/15 bg-slate-900/90 p-5 shadow-2xl"
                    >
                        <div
                            class="mb-4 flex items-center justify-between border-b border-white/10 pb-3"
                        >
                            <span class="text-xs font-semibold tracking-wider text-slate-400 uppercase">
                                Illustrative Console View
                            </span>
                            <span
                                class="rounded-full bg-emerald-500/20 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-300"
                            >
                                LIVE 3x3
                            </span>
                        </div>

                        <div
                            class="grid grid-cols-3 items-center gap-3 rounded-xl bg-slate-950/80 p-4 text-center"
                        >
                            <div>
                                <p class="text-xs font-medium text-slate-400">
                                    HOME SIDE
                                </p>
                                <p class="mt-1 text-3xl font-extrabold tabular-nums">
                                    --
                                </p>
                            </div>
                            <div>
                                <p class="text-xs font-semibold text-orange-400">
                                    PERIOD
                                </p>
                                <p class="mt-1 text-sm font-bold text-slate-200">
                                    P1 &bull; 3x3
                                </p>
                            </div>
                            <div>
                                <p class="text-xs font-medium text-slate-400">
                                    AWAY SIDE
                                </p>
                                <p class="mt-1 text-3xl font-extrabold tabular-nums">
                                    --
                                </p>
                            </div>
                        </div>

                        <div class="mt-4 grid grid-cols-2 gap-3 text-xs">
                            <div
                                class="rounded-lg border border-white/10 bg-white/5 p-3"
                            >
                                <p class="font-semibold text-slate-200">
                                    7-Zone Court Input
                                </p>
                                <p class="mt-1 text-slate-400">
                                    Tap court coordinates to log 1PT &amp; 2PT
                                    attempts.
                                </p>
                            </div>
                            <div
                                class="rounded-lg border border-white/10 bg-white/5 p-3"
                            >
                                <p class="font-semibold text-slate-200">
                                    Instant Box Score
                                </p>
                                <p class="mt-1 text-slate-400">
                                    Auto-recalculated FG%, REB, AST, STL, and TO.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Features Section -->
        <section id="features" class="mx-auto max-w-6xl px-4 py-20 sm:px-6">
            <div class="mx-auto max-w-2xl text-center">
                <p
                    class="text-xs font-semibold tracking-widest text-orange-600 uppercase dark:text-orange-400"
                >
                    Built for 3x3 Operations
                </p>
                <h2 class="mt-2 text-3xl font-extrabold tracking-tight sm:text-4xl">
                    Complete Match Workflow from Setup to Official Sheet
                </h2>
                <p class="mt-3 text-muted-foreground">
                    Everything required to run tournaments, score games live, and
                    deliver accurate shot and box score analytics.
                </p>
            </div>

            <div class="mt-12 grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3">
                <div
                    v-for="feature in features"
                    :key="feature.title"
                    class="rounded-2xl border border-border bg-card p-6 shadow-xs transition-shadow hover:shadow-md"
                >
                    <div
                        class="mb-4 flex size-10 items-center justify-center rounded-xl bg-orange-500/10 text-orange-600 dark:text-orange-400"
                    >
                        <component :is="feature.icon" class="size-5" />
                    </div>
                    <h3 class="text-base font-bold text-foreground">
                        {{ feature.title }}
                    </h3>
                    <p class="mt-2 text-sm leading-relaxed text-muted-foreground">
                        {{ feature.description }}
                    </p>
                </div>
            </div>
        </section>

        <!-- Product Previews Section -->
        <section
            id="previews"
            class="border-t border-border bg-muted/30 py-20"
        >
            <div class="mx-auto max-w-6xl px-4 sm:px-6">
                <div class="max-w-2xl">
                    <p
                        class="text-xs font-semibold tracking-widest text-orange-600 uppercase dark:text-orange-400"
                    >
                        Interface Previews
                    </p>
                    <h2 class="mt-2 text-3xl font-extrabold tracking-tight">
                        Designed for Speed Courtside and Clarity in Print
                    </h2>
                    <p class="mt-2 text-sm text-muted-foreground">
                        Illustrative layout previews of HoopLytic&apos;s three core
                        reporting and scoring views.
                    </p>
                </div>

                <div class="mt-10 grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <!-- Preview 1: Live Scorer -->
                    <div
                        class="flex flex-col justify-between rounded-2xl border border-border bg-card p-6"
                    >
                        <div>
                            <span
                                class="text-xs font-semibold text-orange-600 uppercase dark:text-orange-400"
                            >
                                01 &bull; Live Scorer
                            </span>
                            <h3 class="mt-1 text-lg font-bold">
                                Contextual Action Flow
                            </h3>
                            <p class="mt-2 text-sm text-muted-foreground">
                                Possession-aware player eligibility, half-court
                                shot plotting, and play-by-play audit trail.
                            </p>
                        </div>
                        <div
                            class="mt-6 rounded-xl border border-border bg-muted/50 p-4 text-xs text-muted-foreground"
                        >
                            <div class="flex justify-between font-semibold text-foreground">
                                <span>On-Court Lineup</span>
                                <span>Possession Arrow</span>
                            </div>
                            <div class="mt-2 grid grid-cols-3 gap-2">
                                <div class="rounded bg-background p-2 text-center">
                                    Player 1
                                </div>
                                <div class="rounded bg-background p-2 text-center">
                                    Player 2
                                </div>
                                <div class="rounded bg-background p-2 text-center">
                                    Player 3
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Preview 2: Shot Zone Report -->
                    <div
                        class="flex flex-col justify-between rounded-2xl border border-border bg-card p-6"
                    >
                        <div>
                            <span
                                class="text-xs font-semibold text-emerald-600 uppercase dark:text-emerald-400"
                            >
                                02 &bull; Shot Zone Report
                            </span>
                            <h3 class="mt-1 text-lg font-bold">
                                7-Zone Heat Map
                            </h3>
                            <p class="mt-2 text-sm text-muted-foreground">
                                Color-coded shooting efficiency across every half
                                court zone, aggregatable across multiple games.
                            </p>
                        </div>
                        <div
                            class="mt-6 flex items-center justify-center rounded-xl border border-border bg-muted/50 p-4"
                        >
                            <svg
                                viewBox="0 0 200 130"
                                class="h-28 w-full max-w-[200px] text-emerald-500"
                                fill="none"
                            >
                                <rect
                                    x="10"
                                    y="10"
                                    width="180"
                                    height="110"
                                    rx="6"
                                    stroke="currentColor"
                                    stroke-opacity="0.4"
                                    stroke-width="2"
                                />
                                <path
                                    d="M 30 10 V 55 A 70 70 0 0 0 170 55 V 10"
                                    stroke="currentColor"
                                    stroke-width="2"
                                    fill="currentColor"
                                    fill-opacity="0.1"
                                />
                                <rect
                                    x="72"
                                    y="10"
                                    width="56"
                                    height="58"
                                    stroke="currentColor"
                                    stroke-width="2"
                                    fill="currentColor"
                                    fill-opacity="0.2"
                                />
                            </svg>
                        </div>
                    </div>

                    <!-- Preview 3: Official Match Report -->
                    <div
                        class="flex flex-col justify-between rounded-2xl border border-border bg-card p-6"
                    >
                        <div>
                            <span
                                class="text-xs font-semibold text-sky-600 uppercase dark:text-sky-400"
                            >
                                03 &bull; Match Report
                            </span>
                            <h3 class="mt-1 text-lg font-bold">
                                Formal Box Score &amp; CSV
                            </h3>
                            <p class="mt-2 text-sm text-muted-foreground">
                                18-column player statistics, team totals,
                                scoring breakdowns, and A4 print formatting.
                            </p>
                        </div>
                        <div
                            class="mt-6 space-y-2 rounded-xl border border-border bg-muted/50 p-4 text-xs text-muted-foreground"
                        >
                            <div class="flex justify-between font-semibold text-foreground">
                                <span>Scoring Breakdown</span>
                                <span>Team A | Team B</span>
                            </div>
                            <div class="flex justify-between">
                                <span>Points in Paint</span>
                                <span>-- | --</span>
                            </div>
                            <div class="flex justify-between">
                                <span>Second Chance Pts</span>
                                <span>-- | --</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Footer -->
        <footer class="border-t border-border bg-background py-10">
            <div
                class="mx-auto flex max-w-6xl flex-col items-center justify-between gap-4 px-4 text-sm text-muted-foreground sm:flex-row sm:px-6"
            >
                <div class="flex items-center gap-2 font-semibold text-foreground">
                    <AppLogoIcon class="size-5 fill-current text-orange-500" />
                    <span>HoopLytic</span>
                </div>
                <p>
                    3x3 Basketball Match Management, Live Scoring &amp; Shot Zone
                    Analytics
                </p>
            </div>
        </footer>
    </div>
</template>
