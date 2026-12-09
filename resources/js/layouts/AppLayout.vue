<script setup lang="ts">
import AppLayout from '@/layouts/app/AppSidebarLayout.vue';
import type { BreadcrumbItem } from '@/types';

const { breadcrumbs = [], fill = false } = defineProps<{
    breadcrumbs?: BreadcrumbItem[];
    /** Workspace pages fill the window on large screens and scroll their own panels. */
    fill?: boolean;
}>();
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs" :fill="fill">
        <slot />
    </AppLayout>
</template>
