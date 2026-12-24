<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    ArrowUpRight,
    Boxes,
    ClipboardList,
    GitCompareArrows,
    LayoutGrid,
    PackageSearch,
    Upload,
} from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavFooter from '@/components/NavFooter.vue';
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
import type { NavItem } from '@/types';

const baseNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutGrid,
    },
    {
        title: 'Sourcing Requests',
        href: '/requests',
        icon: ClipboardList,
    },
    {
        title: 'Sourcing Catalog',
        href: '/catalog',
        icon: PackageSearch,
    },
    {
        title: 'Drop-In Replacements',
        href: '/replacements',
        icon: GitCompareArrows,
    },
    {
        title: 'OEM Surplus',
        href: '/surplus',
        icon: Boxes,
    },
    {
        title: 'Submit RFQ',
        href: '/rfq',
        icon: ArrowUpRight,
    },
];

const page = usePage();

const mainNavItems = computed<NavItem[]>(() => {
    const user = page.props.auth.user;
    const canUpload =
        user.account_status === 'approved' &&
        ['stockist', 'distributor'].includes(String(user.account_type));

    return canUpload
        ? [
              ...baseNavItems,
              { title: 'My Stock', href: '/my-stock', icon: Upload },
          ]
        : baseNavItems;
});

const footerNavItems: NavItem[] = [
    {
        title: 'Our Model',
        href: '/model',
        icon: Boxes,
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
            <NavFooter :items="footerNavItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
