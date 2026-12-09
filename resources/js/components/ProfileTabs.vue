<script setup lang="ts" generic="T extends string">
import { cn } from '@/lib/utils';

/** Tabs across the top of a record's page, each with how much it holds. */
defineProps<{
    tabs: { value: T; label: string; count?: number }[];
    label: string;
}>();

const tab = defineModel<T>({ required: true });
</script>

<template>
    <div
        role="tablist"
        :aria-label="label"
        class="flex [scrollbar-width:none] gap-6 overflow-x-auto border-b"
    >
        <button
            v-for="item in tabs"
            :key="item.value"
            type="button"
            role="tab"
            :aria-selected="tab === item.value"
            :class="
                cn(
                    '-mb-px flex shrink-0 items-center gap-2 border-b-2 pt-1 pb-3 text-sm font-medium whitespace-nowrap transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                    tab === item.value
                        ? 'border-primary text-foreground'
                        : 'border-transparent text-muted-foreground hover:text-foreground',
                )
            "
            @click="tab = item.value"
        >
            {{ item.label }}
            <span
                v-if="item.count"
                :class="
                    cn(
                        'rounded-full px-1.5 text-xs tabular-nums',
                        tab === item.value
                            ? 'bg-primary/10 text-primary'
                            : 'bg-muted text-muted-foreground',
                    )
                "
                >{{ item.count }}</span
            >
        </button>
    </div>
</template>
