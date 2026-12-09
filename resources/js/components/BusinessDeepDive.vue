<script setup lang="ts">
import { ExternalLink, Sparkles } from '@lucide/vue';
import { useIntervalFn, useNow } from '@vueuse/core';
import { computed } from 'vue';
import RiskScore from '@/components/RiskScore.vue';
import { Spinner } from '@/components/ui/spinner';
import { timeAgo } from '@/lib/utils';
import type { DeepDive } from '@/types';

/** AI research into the business: follow it, and read what it found. Reviewers only. */
const props = defineProps<{
    deepDive: DeepDive | null;
}>();

const now = useNow({ scheduler: (cb) => useIntervalFn(cb, 10000) });

const status = computed(() => props.deepDive?.status.value ?? null);
const inProgress = computed(
    () => status.value === 'queued' || status.value === 'running',
);
/** A run waiting this long probably has no queue worker. */
const stuck = computed(
    () =>
        status.value === 'queued' &&
        props.deepDive?.created_at != null &&
        now.value.getTime() - Date.parse(props.deepDive.created_at) > 60000,
);

const date = (value: string) =>
    new Date(value).toLocaleString(undefined, {
        month: 'short',
        day: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
    });
</script>

<template>
    <section
        class="space-y-4 rounded-2xl bg-indigo-50/60 p-5 ring-1 ring-indigo-100 dark:bg-indigo-950/30 dark:ring-indigo-900/60"
        aria-labelledby="deep-dive-title"
        :aria-busy="inProgress"
    >
        <header class="flex items-start justify-between gap-3">
            <div>
                <h2 id="deep-dive-title" class="font-semibold">AI deep dive</h2>
                <p class="text-xs text-muted-foreground">
                    Unverified until a reviewer checks it
                </p>
            </div>
            <RiskScore
                v-if="status === 'completed' && deepDive?.risk_score != null"
                :score="deepDive.risk_score"
            />
        </header>

        <p v-if="!deepDive" class="text-sm text-muted-foreground">
            Not researched yet. A deep dive reads state business registries,
            contracts, filings and news for who is behind this business, and
            draws what it finds onto the connection board.
        </p>

        <div
            v-else-if="inProgress"
            class="flex items-start gap-3 rounded-lg bg-muted/60 p-3 text-sm"
            role="status"
        >
            <Spinner class="mt-0.5 shrink-0" />
            <div>
                <p class="font-medium">
                    {{
                        status === 'running'
                            ? 'Researching…'
                            : 'Waiting to start…'
                    }}
                </p>
                <p class="text-muted-foreground">
                    <template v-if="status === 'running' && deepDive.started_at"
                        >Started {{ timeAgo(deepDive.started_at, now) }}. This
                        usually takes a few minutes; results appear here on
                        their own.</template
                    >
                    <template v-else-if="stuck"
                        >Deep dives run in the background queue. If it doesn't
                        start, check that a queue worker is running.</template
                    >
                    <template v-else
                        >Queued {{ date(deepDive.created_at!) }}.</template
                    >
                </p>
            </div>
        </div>

        <p
            v-else-if="status === 'failed'"
            role="alert"
            class="rounded-lg border border-destructive/40 p-3 text-sm text-destructive"
        >
            The deep dive failed: {{ deepDive.error }}
        </p>

        <template v-else>
            <p
                class="border-l-2 border-indigo-300 pl-3 text-sm leading-6 dark:border-indigo-700"
            >
                {{ deepDive.summary }}
            </p>

            <div v-if="deepDive.concerns.length" class="space-y-2">
                <h3 class="text-xs font-medium text-muted-foreground">
                    Concerns
                </h3>
                <ul class="space-y-3">
                    <li
                        v-for="concern in deepDive.concerns"
                        :key="concern.title"
                        class="border-l-2 border-orange-400 pl-3 text-sm"
                    >
                        <p class="font-medium">{{ concern.title }}</p>
                        <p class="text-muted-foreground">
                            {{ concern.detail }}
                        </p>
                        <a
                            v-if="concern.url"
                            :href="concern.url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex items-center gap-1 text-xs font-medium text-primary hover:underline"
                        >
                            Source <ExternalLink class="size-3" />
                        </a>
                    </li>
                </ul>
            </div>
            <p v-else class="text-sm text-muted-foreground">
                No concerns recorded.
            </p>

            <p class="text-xs text-muted-foreground">
                {{
                    [
                        deepDive.completed_at
                            ? `Completed ${date(deepDive.completed_at)}`
                            : null,
                        deepDive.requester ? `by ${deepDive.requester}` : null,
                        deepDive.model,
                        deepDive.web_searches
                            ? `${deepDive.web_searches} searches`
                            : null,
                        deepDive.cost_usd != null
                            ? `$${deepDive.cost_usd.toFixed(2)}`
                            : null,
                    ]
                        .filter(Boolean)
                        .join(' · ')
                }}
            </p>
        </template>
    </section>
</template>
