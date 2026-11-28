<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { getInitials } from '@/composables/useInitials';
import { edit as profileEdit } from '@/routes/profile';
import type { BreadcrumbItem } from '@/types';

const props = withDefaults(
    defineProps<{
        breadcrumbs?: BreadcrumbItem[];
    }>(),
    {
        breadcrumbs: () => [],
    },
);

const page = usePage();
const user = computed(() => page.props.auth?.user);
const currentTeam = computed(() => page.props.currentTeam);
const pageTitle = computed(() => {
    if (props.breadcrumbs.length === 0) {
        return 'Dashboard';
    }

    return props.breadcrumbs[props.breadcrumbs.length - 1].title;
});
</script>

<template>
    <header
        class="flex h-16 shrink-0 items-center justify-between gap-4 border-b border-sidebar-border/70 px-6 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:px-4"
    >
        <div class="flex min-w-0 items-center gap-2">
            <SidebarTrigger class="-ml-1 shrink-0" />
            <template v-if="breadcrumbs && breadcrumbs.length > 0">
                <Breadcrumbs :breadcrumbs="breadcrumbs" />
            </template>
            <h1 v-else class="truncate text-sm font-semibold text-foreground">
                {{ pageTitle }}
            </h1>
        </div>

        <div v-if="user" class="flex shrink-0 items-center gap-3">
            <Badge
                v-if="currentTeam"
                variant="outline"
                class="hidden sm:inline-flex"
            >
                {{ currentTeam.name }}
            </Badge>
            <Link
                :href="profileEdit().url"
                class="flex items-center gap-2 rounded-md px-2 py-1 transition-colors hover:bg-accent"
            >
                <Avatar class="h-7 w-7">
                    <AvatarImage
                        v-if="user.avatar"
                        :src="user.avatar"
                        :alt="user.name"
                    />
                    <AvatarFallback class="text-xs font-medium">
                        {{ getInitials(user.name) }}
                    </AvatarFallback>
                </Avatar>
                <div class="hidden text-left leading-tight md:block">
                    <p class="text-xs font-medium text-foreground">
                        {{ user.name }}
                    </p>
                    <p class="text-[11px] text-muted-foreground">
                        {{ user.email }}
                    </p>
                </div>
            </Link>
        </div>
    </header>
</template>
