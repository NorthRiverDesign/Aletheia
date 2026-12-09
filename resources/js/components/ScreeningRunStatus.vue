<script setup lang="ts">
import { computed } from 'vue';
import { Spinner } from '@/components/ui/spinner';
import type { ScreeningRun } from '@/types';

/** A county screening in progress, or one that failed, with how far it got. */
const props = defineProps<{
    run: ScreeningRun;
    now: Date;
}>();

/** Waiting this long probably means no queue worker is running. */
const stuck = computed(
    () =>
        props.run.status === 'queued' &&
        props.run.created_at !== null &&
        props.now.getTime() - Date.parse(props.run.created_at) > 60000,
);
</script>

<template>
    <div
        v-if="run.status === 'failed'"
        role="alert"
        class="rounded-lg border border-destructive/40 p-3 text-sm"
    >
        <p class="font-medium text-destructive">
            Screening {{ run.county }} County, {{ run.state }} failed
        </p>
        <p class="text-muted-foreground">{{ run.error }}</p>
    </div>
    <div
        v-else
        class="space-y-2 rounded-lg bg-muted/60 p-3 text-sm"
        role="status"
    >
        <p class="flex items-center gap-2">
            <Spinner class="shrink-0" />
            <span class="min-w-0">
                <span class="font-medium"
                    >Screening {{ run.county }} County, {{ run.state }}</span
                >
                <span class="text-muted-foreground">
                    ·
                    {{
                        run.status === 'queued'
                            ? 'Waiting to start'
                            : (run.stage ?? 'Starting')
                    }}{{ run.progress !== null ? ` · ${run.progress}%` : '' }}
                </span>
            </span>
        </p>
        <div
            v-if="run.status === 'running'"
            class="h-1.5 overflow-hidden rounded-full bg-background"
        >
            <div
                class="h-full rounded-full bg-primary transition-[width] duration-700"
                :class="
                    run.progress === null && 'w-1/3 motion-safe:animate-pulse'
                "
                :style="
                    run.progress !== null ? { width: `${run.progress}%` } : {}
                "
            />
        </div>
        <p v-if="stuck" class="text-xs text-muted-foreground">
            Screenings run in the background queue. If it doesn't start, check
            that a queue worker is running (composer run dev starts one).
        </p>
    </div>
</template>
