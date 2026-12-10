<script setup lang="ts">
import { computed } from 'vue';
import { businessIcon, flagColor } from '@/lib/businesses';
import { cn } from '@/lib/utils';
import type { BusinessOrigin } from '@/types';

/** A business's icon in its color: what it was flagged for, or how it was found. */
const props = withDefaults(
    defineProps<{
        rules: string[];
        origin?: BusinessOrigin | null;
        size?: 'sm' | 'md' | 'lg';
    }>(),
    { origin: null, size: 'sm' },
);

const icon = computed(() => businessIcon(props.rules, props.origin));
</script>

<template>
    <span
        :class="
            cn(
                'inline-flex shrink-0 items-center justify-center rounded-full text-white shadow-sm ring-2 ring-white dark:ring-background',
                size === 'sm' && 'size-6 [&_svg]:size-3.5',
                size === 'md' && 'size-8 [&_svg]:size-4',
                size === 'lg' && 'size-12 [&_svg]:size-6',
            )
        "
        :style="{ backgroundColor: flagColor(rules.length) }"
        aria-hidden="true"
    >
        <component :is="icon" :stroke-width="2.25" />
    </span>
</template>
