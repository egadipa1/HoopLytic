<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    Activity,
    ArrowLeft,
    BadgeCheck,
    Shield,
    Trophy,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { dashboard } from '@/routes';
import type { Team } from '@/types';

const props = defineProps<{
    section: 'games' | 'teams' | 'players' | 'tournaments' | 'officials';
    title: string;
    description: string;
    count: number;
    itemLabel: string;
}>();

defineOptions({
    layout: (props: { currentTeam?: Team | null; title?: string }) => ({
        breadcrumbs: [
            {
                title: 'Dashboard',
                href: props.currentTeam
                    ? dashboard(props.currentTeam.slug).url
                    : '/',
            },
            ...(props.title
                ? [
                      {
                          title: props.title,
                          href: '#',
                      },
                  ]
                : []),
        ],
    }),
});

const page = usePage();
const dashboardHref = computed(() =>
    page.props.currentTeam
        ? dashboard(page.props.currentTeam.slug).url
        : '/',
);

const sectionIcon = computed(() => {
    switch (props.section) {
        case 'games':
            return Activity;
        case 'teams':
            return Shield;
        case 'players':
            return Users;
        case 'tournaments':
            return Trophy;
        case 'officials':
            return BadgeCheck;
    }
});
</script>

<template>
    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <Head :title="title" />

        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <div class="flex items-center gap-3">
                <div
                    class="flex size-10 items-center justify-center rounded-lg border border-border bg-card"
                >
                    <component
                        :is="sectionIcon"
                        class="size-5 text-foreground"
                    />
                </div>
                <div class="flex flex-col gap-0.5">
                    <div class="flex items-center gap-2">
                        <h2
                            class="text-2xl font-bold tracking-tight text-foreground"
                        >
                            {{ title }}
                        </h2>
                        <Badge variant="secondary" class="tabular-nums">
                            {{ count }} {{ itemLabel }}
                        </Badge>
                    </div>
                    <p class="text-sm text-muted-foreground">
                        {{ description }}
                    </p>
                </div>
            </div>

            <Button variant="outline" as-child>
                <Link :href="dashboardHref">
                    <ArrowLeft class="size-4" />
                    Back to Dashboard
                </Link>
            </Button>
        </div>

        <Card>
            <CardHeader>
                <CardTitle>{{ title }} Workspace</CardTitle>
                <CardDescription>
                    You currently have {{ count }} {{ itemLabel }} in your
                    account.
                </CardDescription>
            </CardHeader>
            <CardContent
                class="flex flex-col items-center justify-center gap-4 py-12 text-center"
            >
                <component
                    :is="sectionIcon"
                    class="size-10 text-muted-foreground/50"
                />
                <div class="flex max-w-md flex-col gap-1">
                    <p class="text-sm font-medium text-foreground">
                        {{ title }} management interface is ready for the next
                        feature batch.
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Backend domain models and actions are active and
                        protected by user ownership.
                    </p>
                </div>
                <Button variant="outline" size="sm" as-child>
                    <Link :href="dashboardHref">Return to Dashboard</Link>
                </Button>
            </CardContent>
        </Card>
    </div>
</template>
