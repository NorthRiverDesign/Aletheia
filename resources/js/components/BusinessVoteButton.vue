<script setup lang="ts">
import { useHttp } from '@inertiajs/vue3';
import { ChevronUp } from '@lucide/vue';
import { ref, watch } from 'vue';
import VoteController from '@/actions/App/Http/Controllers/VoteController';
import { cn } from '@/lib/utils';

/**
 * An upvote for a flagged business, saved without reloading the page, so the map keeps its view
 * and selection. Members vote for the businesses they want looked into.
 */
const props = defineProps<{
    businessId: number;
    count: number;
    voted: boolean;
}>();

const emit = defineEmits<{
    voted: [count: number, voted: boolean];
}>();

const count = ref(props.count);
const voted = ref(props.voted);
const failed = ref(false);
const http = useHttp();

watch(
    () => [props.businessId, props.count, props.voted] as const,
    ([, newCount, newVoted]) => {
        count.value = newCount;
        voted.value = newVoted;
    },
);

async function toggle() {
    failed.value = false;

    try {
        const answer = (await http.submit(
            VoteController.business(props.businessId),
        )) as { votes_count: number; has_voted: boolean };

        count.value = answer.votes_count;
        voted.value = answer.has_voted;
        emit('voted', answer.votes_count, answer.has_voted);
    } catch {
        failed.value = true;
    }
}
</script>

<template>
    <div class="flex items-center gap-2">
        <button
            type="button"
            :disabled="http.processing"
            :aria-pressed="voted"
            :aria-label="voted ? 'Remove your upvote' : 'Upvote this business'"
            :class="
                cn(
                    'flex w-12 shrink-0 flex-col items-center rounded-md border px-2 py-1 text-sm font-medium transition-colors disabled:opacity-50',
                    voted
                        ? 'border-primary bg-primary text-primary-foreground'
                        : 'hover:bg-accent',
                )
            "
            @click="toggle"
        >
            <ChevronUp class="size-4" />
            <span class="tabular-nums">{{ count }}</span>
        </button>
        <p v-if="failed" role="alert" class="text-xs text-destructive">
            Your vote wasn't saved. Try again.
        </p>
    </div>
</template>
