<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { CalendarDays, ChartColumn, Flag, LayoutGrid, Tags } from '@lucide/vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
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
import calendarItems from '@/routes/calendar-items';
import categories from '@/routes/categories';
import flags from '@/routes/flags';
import insights from '@/routes/insights';
import subCategories from '@/routes/sub-categories';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutGrid,
    },
    {
        title: 'Calendar items',
        href: calendarItems.index(),
        icon: CalendarDays,
        items: [
            {
                title: 'Day view',
                href: calendarItems.day(),
            },
            {
                title: 'Week view',
                href: calendarItems.week(),
            },
            {
                title: 'Month view',
                href: calendarItems.month(),
            },
            {
                title: 'New calendar item',
                href: calendarItems.create(),
            },
        ],
    },
    {
        title: 'Categories',
        href: categories.index(),
        icon: Tags,
        items: [
            {
                title: 'New category',
                href: categories.create(),
            },
            {
                title: 'New sub-category',
                href: subCategories.create(),
            },
        ],
    },
    {
        title: 'Flags',
        href: flags.index(),
        icon: Flag,
        items: [
            {
                title: 'New flag',
                href: flags.create(),
            },
        ],
    },
    {
        title: 'Insights',
        href: insights.index(),
        icon: ChartColumn,
        matchChildren: true,
    },
];
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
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
