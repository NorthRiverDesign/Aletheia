<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { AlertTriangle, CheckCircle2 } from '@lucide/vue';
import { useIntervalFn, useNow } from '@vueuse/core';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import { timeAgo } from '@/lib/utils';
import { admin } from '@/routes';
import { show as showAnalysis } from '@/routes/analyses';
import {
    index as businessesIndex,
    show as showBusiness,
} from '@/routes/businesses';
import { index as findingsIndex, show as showFinding } from '@/routes/findings';
import { index as membersIndex } from '@/routes/members';
import { index as referencesIndex } from '@/routes/reference-sources';
import { index as targetsIndex } from '@/routes/targets';
import { index as vectorsIndex } from '@/routes/vectors';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Administration', href: admin() }],
    },
});

const props = defineProps<{
    queue: {
        driver: string;
        inspectable: boolean;
        pending: number | null;
        oldest_pending_at: string | null;
        failed: number | null;
        last_failure: { at: string; job: string; error: string } | null;
    };
    ai: {
        provider: string;
        model: string;
        key_set: boolean;
        web_search: boolean;
        auto_verify: boolean;
        cooldown_hours: number;
        deep_dive_cooldown_hours: number;
        runs: {
            kind: string;
            label: string;
            total: number;
            running: number;
            failed: number;
            cost_usd: number;
            tokens: number;
            web_searches: number;
        }[];
    };
    failures: {
        kind: 'deep_dive' | 'analysis' | 'verification' | 'screening';
        id: number;
        subject: string | null;
        subject_id: number | null;
        error: string | null;
        at: string | null;
    }[];
    backlog: {
        proposed_vectors: number;
        proposed_targets: number;
        pending_findings: number;
        unverified_links: number;
        unverified_references: number;
    };
    businesses: {
        total: number;
        flagged: number;
        added: number;
        researched: number;
    };
    members: {
        total: number;
        admins: number;
        contributors: number;
        banned: number;
        new_this_week: number;
    };
    usageDays: number;
}>();

const now = useNow({ scheduler: (cb) => useIntervalFn(cb, 30000) });

/** Work queued this long with nothing picking it up suggests no worker is running. */
const stalled = computed(
    () =>
        props.queue.oldest_pending_at !== null &&
        now.value.getTime() - Date.parse(props.queue.oldest_pending_at) >
            120000,
);

const spend = computed(() =>
    props.ai.runs.reduce((total, run) => total + run.cost_usd, 0),
);

const backlog = computed(() => [
    {
        label: 'Leads waiting for review',
        count: props.backlog.pending_findings,
        href: findingsIndex(),
    },
    {
        label: 'Proposed targets',
        count: props.backlog.proposed_targets,
        href: targetsIndex({ query: { status: 'proposed' } }),
    },
    {
        label: 'Proposed fraud vectors',
        count: props.backlog.proposed_vectors,
        href: vectorsIndex({ query: { status: 'proposed' } }),
    },
    {
        label: 'Unverified research links',
        count: props.backlog.unverified_references,
        href: referencesIndex(),
    },
    {
        label: 'Unverified people, organizations and addresses',
        count: props.backlog.unverified_links,
        href: businessesIndex({ query: { unverified: 1 } }),
    },
]);

const failureLabel = {
    deep_dive: 'Deep dive',
    analysis: 'Vector analysis',
    verification: 'Fact check',
    screening: 'County screening',
} as const;

function failureHref(failure: (typeof props.failures)[number]) {
    if (failure.kind === 'screening') {
        return referencesIndex();
    }

    if (failure.subject_id === null) {
        return null;
    }

    return failure.kind === 'deep_dive'
        ? showBusiness(failure.subject_id)
        : failure.kind === 'analysis'
          ? showAnalysis(failure.subject_id)
          : showFinding(failure.subject_id);
}

const money = (value: number) => `$${value.toFixed(2)}`;
</script>

<template>
    <Head title="Administration" />

    <div class="flex flex-1 flex-col gap-8 p-4 lg:max-w-6xl">
        <Heading
            title="Administration"
            description="Whether background work is flowing, what AI research costs, what failed, and what waits for review."
        />

        <section class="grid gap-3 md:grid-cols-3" aria-label="Platform health">
            <div class="rounded-xl border p-4">
                <p class="text-xs font-medium text-muted-foreground">
                    Background queue
                </p>
                <template v-if="queue.inspectable">
                    <p class="mt-1 flex items-center gap-2 font-semibold">
                        <AlertTriangle
                            v-if="stalled"
                            class="size-4 text-amber-600"
                        />
                        <CheckCircle2 v-else class="size-4 text-emerald-600" />
                        {{
                            stalled
                                ? 'Work is waiting'
                                : queue.pending
                                  ? `${queue.pending} job${queue.pending === 1 ? '' : 's'} in progress`
                                  : 'Idle'
                        }}
                    </p>
                    <p class="text-sm text-muted-foreground">
                        <template v-if="stalled"
                            >The oldest job has waited
                            {{ timeAgo(queue.oldest_pending_at!, now) }}. Check
                            that a queue worker is running.</template
                        >
                        <template v-else
                            >Deep dives, analyses and fact checks run
                            here.</template
                        >
                    </p>
                </template>
                <p v-else class="mt-1 text-sm text-muted-foreground">
                    The {{ queue.driver }} queue can't be inspected from here.
                </p>
            </div>

            <div class="rounded-xl border p-4">
                <p class="text-xs font-medium text-muted-foreground">
                    Failed jobs
                </p>
                <p class="mt-1 text-2xl font-semibold tabular-nums">
                    {{ queue.failed ?? '—' }}
                </p>
                <p
                    v-if="queue.last_failure"
                    class="line-clamp-2 text-sm text-muted-foreground"
                    :title="queue.last_failure.error"
                >
                    Last: {{ queue.last_failure.job }},
                    {{ timeAgo(queue.last_failure.at, now) }}.
                    {{ queue.last_failure.error }}
                </p>
            </div>

            <div class="rounded-xl border p-4">
                <p class="text-xs font-medium text-muted-foreground">
                    AI provider
                </p>
                <p class="mt-1 font-semibold">{{ ai.provider }}</p>
                <p class="text-sm text-muted-foreground">
                    {{ ai.model }} · web search
                    {{ ai.web_search ? 'on' : 'off' }}
                </p>
                <p
                    v-if="!ai.key_set"
                    class="mt-1 text-sm font-medium text-destructive"
                >
                    No API key is set, so AI runs will fail.
                </p>
            </div>
        </section>

        <section class="space-y-3">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <Heading
                    variant="small"
                    :title="`AI runs, last ${usageDays} days`"
                    description="Spend is reported by xAI; Claude runs count tokens only."
                />
                <p class="text-2xl font-semibold tabular-nums">
                    {{ money(spend) }}
                </p>
            </div>
            <div class="overflow-x-auto rounded-xl border">
                <table class="w-full text-sm">
                    <thead
                        class="bg-muted/50 text-left text-xs text-muted-foreground"
                    >
                        <tr>
                            <th class="p-3 font-medium">Kind</th>
                            <th class="p-3 text-right font-medium">Runs</th>
                            <th class="p-3 text-right font-medium">Running</th>
                            <th class="p-3 text-right font-medium">Failed</th>
                            <th class="p-3 text-right font-medium">Tokens</th>
                            <th class="p-3 text-right font-medium">
                                Web searches
                            </th>
                            <th class="p-3 text-right font-medium">Spend</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-for="run in ai.runs" :key="run.kind">
                            <td class="p-3 font-medium">{{ run.label }}</td>
                            <td class="p-3 text-right tabular-nums">
                                {{ run.total }}
                            </td>
                            <td class="p-3 text-right tabular-nums">
                                {{ run.running }}
                            </td>
                            <td
                                class="p-3 text-right tabular-nums"
                                :class="{ 'text-destructive': run.failed > 0 }"
                            >
                                {{ run.failed }}
                            </td>
                            <td class="p-3 text-right tabular-nums">
                                {{ run.tokens.toLocaleString() }}
                            </td>
                            <td class="p-3 text-right tabular-nums">
                                {{ run.web_searches.toLocaleString() }}
                            </td>
                            <td class="p-3 text-right tabular-nums">
                                {{ money(run.cost_usd) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p class="text-xs text-muted-foreground">
                The same pairing is analyzed again after
                {{ ai.cooldown_hours }} hours, and the same business researched
                again after {{ ai.deep_dive_cooldown_hours }} hours.
                {{
                    ai.auto_verify
                        ? 'Every new lead is fact-checked automatically.'
                        : 'Leads are fact-checked when a reviewer asks.'
                }}
            </p>
        </section>

        <div class="grid gap-8 lg:grid-cols-2">
            <section class="space-y-3">
                <Heading variant="small" title="Waiting for review" />
                <ul class="divide-y rounded-xl border">
                    <li v-for="item in backlog" :key="item.label">
                        <Link
                            :href="item.href"
                            class="flex items-center justify-between gap-3 p-3 text-sm hover:bg-accent/40"
                        >
                            {{ item.label }}
                            <span
                                class="rounded-md px-2 py-0.5 text-xs font-medium tabular-nums"
                                :class="
                                    item.count
                                        ? 'bg-orange-100 text-orange-800 dark:bg-orange-950 dark:text-orange-200'
                                        : 'text-muted-foreground'
                                "
                                >{{ item.count }}</span
                            >
                        </Link>
                    </li>
                </ul>
            </section>

            <section class="space-y-3">
                <Heading variant="small" title="Recent failures" />
                <ul v-if="failures.length" class="divide-y rounded-xl border">
                    <li
                        v-for="failure in failures"
                        :key="`${failure.kind}-${failure.id}`"
                        class="space-y-0.5 p-3 text-sm"
                    >
                        <p class="flex flex-wrap items-baseline gap-x-2">
                            <span class="font-medium">{{
                                failureLabel[failure.kind]
                            }}</span>
                            <Link
                                v-if="failureHref(failure)"
                                :href="failureHref(failure)!"
                                class="truncate text-primary hover:underline"
                                >{{ failure.subject }}</Link
                            >
                            <span
                                v-if="failure.at"
                                class="text-xs text-muted-foreground"
                                >{{ timeAgo(failure.at, now) }}</span
                            >
                        </p>
                        <p class="line-clamp-2 text-muted-foreground">
                            {{ failure.error }}
                        </p>
                    </li>
                </ul>
                <p
                    v-else
                    class="rounded-xl border border-dashed p-4 text-sm text-muted-foreground"
                >
                    Nothing has failed.
                </p>
            </section>
        </div>

        <div class="grid gap-3 md:grid-cols-2">
            <Link
                :href="businessesIndex()"
                class="rounded-xl border p-4 hover:bg-accent/40"
            >
                <p class="text-xs font-medium text-muted-foreground">
                    Businesses
                </p>
                <p class="mt-1 text-2xl font-semibold tabular-nums">
                    {{ businesses.total.toLocaleString() }}
                </p>
                <p class="text-sm text-muted-foreground">
                    {{ businesses.flagged.toLocaleString() }} flagged ·
                    {{ businesses.added.toLocaleString() }} added by members ·
                    {{ businesses.researched.toLocaleString() }} researched
                </p>
            </Link>
            <Link
                :href="membersIndex()"
                class="rounded-xl border p-4 hover:bg-accent/40"
            >
                <p class="text-xs font-medium text-muted-foreground">Members</p>
                <p class="mt-1 text-2xl font-semibold tabular-nums">
                    {{ members.total.toLocaleString() }}
                </p>
                <p class="text-sm text-muted-foreground">
                    {{ members.admins }} admins ·
                    {{ members.contributors }} contributors ·
                    {{ members.banned }} banned ·
                    {{ members.new_this_week }} new this week
                </p>
            </Link>
        </div>
    </div>
</template>
