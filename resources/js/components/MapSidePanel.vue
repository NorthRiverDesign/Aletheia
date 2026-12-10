<script setup lang="ts" generic="T extends string">
import { ArrowLeft } from '@lucide/vue';
import { computed } from 'vue';
import { cn } from '@/lib/utils';

/**
 * The map's side panel: tabs over a list, and a selection's details that cover the list instead
 * of pushing it down. The covered list keeps its scroll position for when the details close.
 */
const props = defineProps<{
    tabs: { value: T; label: string; count?: number }[];
    detailOpen: boolean;
}>();

const emit = defineEmits<{ back: [] }>();

const panel = defineModel<T>({ required: true });

const current = computed(
    () => props.tabs.find((tab) => tab.value === panel.value)?.label,
);

function choose(value: T) {
    panel.value = value;

    if (props.detailOpen) {
        emit('back');
    }
}
</script>

<template>
    <aside class="flex min-w-0 flex-col gap-3 lg:min-h-0">
        <div
            role="tablist"
            aria-label="Side panel"
            class="flex shrink-0 [scrollbar-width:none] gap-1 overflow-x-auto rounded-lg bg-muted p-1 text-sm"
        >
            <button
                v-for="tab in props.tabs"
                :key="tab.value"
                type="button"
                role="tab"
                :aria-selected="panel === tab.value"
                :class="
                    cn(
                        'flex flex-auto items-center justify-center gap-1.5 rounded-md px-2.5 py-1.5 font-medium whitespace-nowrap transition-colors',
                        panel === tab.value
                            ? 'bg-background text-foreground shadow-xs'
                            : 'text-muted-foreground hover:text-foreground',
                    )
                "
                @click="choose(tab.value)"
            >
                {{ tab.label }}
                <span
                    v-if="tab.count !== undefined"
                    class="text-xs text-muted-foreground tabular-nums"
                    >{{ tab.count }}</span
                >
            </button>
        </div>

        <div class="relative flex min-h-0 flex-1 flex-col">
            <div
                role="tabpanel"
                :inert="props.detailOpen ? true : undefined"
                :class="
                    cn(
                        'flex min-h-0 flex-1 flex-col gap-3',
                        props.detailOpen && 'max-lg:hidden lg:invisible',
                    )
                "
            >
                <slot :panel="panel" />
            </div>

            <div
                v-if="props.detailOpen"
                class="flex flex-col gap-2 lg:absolute lg:inset-0 lg:overflow-y-auto"
            >
                <button
                    type="button"
                    class="flex w-fit items-center gap-1.5 rounded-md text-sm font-medium text-muted-foreground hover:text-foreground"
                    @click="emit('back')"
                >
                    <ArrowLeft class="size-4" /> Back to {{ current }}
                </button>
                <slot name="detail" />
            </div>
        </div>
    </aside>
</template>
