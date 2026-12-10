<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    Building2,
    ClipboardCheck,
    Crosshair,
    Gauge,
    Library,
    MapIcon,
    MapPin,
    ScanSearch,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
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
import { admin, map } from '@/routes';
import { index as analysesIndex } from '@/routes/analyses';
import { index as businessesIndex } from '@/routes/businesses';
import { index as findingsIndex } from '@/routes/findings';
import { index as membersIndex } from '@/routes/members';
import { index as referencesIndex } from '@/routes/reference-sources';
import { index as targetsIndex } from '@/routes/targets';
import { index as vectorsIndex } from '@/routes/vectors';
import type { NavGroup } from '@/types';

const page = usePage();

const groups = computed<NavGroup[]>(() => {
    const reviewer = page.props.auth.user.is_admin;

    return [
        {
            label: 'Investigate',
            items: [
                { title: 'Map', href: map(), icon: MapIcon },
                {
                    title: 'Businesses',
                    href: businessesIndex(),
                    icon: Building2,
                },
                { title: 'Targets', href: targetsIndex(), icon: MapPin },
            ],
        },
        ...(reviewer
            ? [
                  {
                      label: 'Review',
                      items: [
                          {
                              title: 'Review queue',
                              href: findingsIndex(),
                              icon: ClipboardCheck,
                              badge: page.props.attention?.review,
                          },
                          {
                              title: 'Analyses',
                              href: analysesIndex(),
                              icon: ScanSearch,
                          },
                      ],
                  },
              ]
            : []),
        {
            label: 'Knowledge',
            items: [
                {
                    title: 'Fraud vectors',
                    href: vectorsIndex(),
                    icon: Crosshair,
                },
                {
                    title: 'Data sources',
                    href: referencesIndex(),
                    icon: Library,
                },
            ],
        },
        ...(reviewer
            ? [
                  {
                      label: 'Administration',
                      items: [
                          { title: 'Overview', href: admin(), icon: Gauge },
                          {
                              title: 'Members',
                              href: membersIndex(),
                              icon: Users,
                          },
                      ],
                  },
              ]
            : []),
    ];
});
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="map()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :groups="groups" />
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
