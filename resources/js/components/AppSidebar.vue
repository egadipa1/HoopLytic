<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    Activity,
    BadgeCheck,
    LayoutGrid,
    Shield,
    Trophy,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import TeamSwitcher from '@/components/TeamSwitcher.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { index as basketballTeamsIndex } from '@/routes/basketball-teams';
import { index as gamesIndex } from '@/routes/games';
import { index as officialsIndex } from '@/routes/officials';
import { index as playersIndex } from '@/routes/players';
import { index as tournamentsIndex } from '@/routes/tournaments';
import type { NavItem } from '@/types';

const page = usePage();

const teamSlug = computed(() => page.props.currentTeam?.slug);

const dashboardUrl = computed(() =>
    teamSlug.value ? dashboard(teamSlug.value).url : '/',
);

const mainNavItems = computed<NavItem[]>(() => {
    const slug = teamSlug.value;

    if (!slug) {
        return [
            {
                title: 'Dashboard',
                href: '/',
                icon: LayoutGrid,
            },
        ];
    }

    return [
        {
            title: 'Dashboard',
            href: dashboard(slug).url,
            icon: LayoutGrid,
        },
        {
            title: 'Games',
            href: gamesIndex(slug).url,
            icon: Activity,
        },
        {
            title: 'Regular Teams',
            href: basketballTeamsIndex(slug).url,
            icon: Shield,
        },
        {
            title: 'Players',
            href: playersIndex(slug).url,
            icon: Users,
        },
        {
            title: 'Tournaments',
            href: tournamentsIndex(slug).url,
            icon: Trophy,
        },
        {
            title: 'Officials',
            href: officialsIndex(slug).url,
            icon: BadgeCheck,
        },
    ];
});
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboardUrl">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
            <SidebarMenu>
                <SidebarMenuItem>
                    <TeamSwitcher />
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
