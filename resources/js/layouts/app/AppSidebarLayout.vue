<script setup lang="ts">
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import { Toaster } from '@/components/ui/sonner';
import { cn } from '@/lib/utils';
import type { BreadcrumbItem } from '@/types';

type Props = {
    breadcrumbs?: BreadcrumbItem[];
    fill?: boolean;
};

withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
    fill: false,
});
</script>

<template>
    <AppShell variant="sidebar">
        <AppSidebar />
        <!-- The inset sits 0.5rem from each window edge on medium screens and up. -->
        <AppContent
            variant="sidebar"
            :class="
                cn(
                    'min-w-0 overflow-x-clip',
                    fill && 'lg:h-[calc(100svh-1rem)] lg:overflow-hidden',
                )
            "
        >
            <AppSidebarHeader :breadcrumbs="breadcrumbs" />
            <slot />
        </AppContent>
        <Toaster />
    </AppShell>
</template>
