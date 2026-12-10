<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { Sparkles } from '@lucide/vue';
import { useIntervalFn, useNow } from '@vueuse/core';
import { computed } from 'vue';
import DeepDiveController from '@/actions/App/Http/Controllers/DeepDiveController';
import { Button } from '@/components/ui/button';
import type { DeepDive } from '@/types';

/** Starts AI research into a business, or says why it can't right now. */
const props = defineProps<{
    businessId: number;
    deepDive: DeepDive | null;
}>();

const now = useNow({ scheduler: (cb) => useIntervalFn(cb, 30000) });

const status = computed(() => props.deepDive?.status.value ?? null);
const running = computed(
    () => status.value === 'queued' || status.value === 'running',
);
const coolingDown = computed(
    () =>
        props.deepDive?.cooldown_until != null &&
        Date.parse(props.deepDive.cooldown_until) > now.value.getTime(),
);

const label = computed(() => {
    if (running.value) {
        return 'Researching…';
    }

    if (coolingDown.value) {
        return `Again after ${new Date(props.deepDive!.cooldown_until!).toLocaleString(undefined, { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' })}`;
    }

    return status.value === 'failed'
        ? 'Try the deep dive again'
        : props.deepDive
          ? 'Research again'
          : 'Start a deep dive';
});
</script>

<template>
    <Form
        v-bind="DeepDiveController.store.form(businessId)"
        :options="{ preserveScroll: true }"
        #default="{ processing }"
    >
        <Button
            type="submit"
            :variant="deepDive && !running ? 'secondary' : 'default'"
            :disabled="processing || running || coolingDown"
        >
            <Sparkles :class="running && 'motion-safe:animate-pulse'" />
            {{ label }}
        </Button>
    </Form>
</template>
