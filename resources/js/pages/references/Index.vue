<script setup lang="ts">
import { Form, Head, router, usePoll } from '@inertiajs/vue3';
import { Database, ExternalLink, RefreshCw } from '@lucide/vue';
import { useIntervalFn, useNow } from '@vueuse/core';
import { computed, watch } from 'vue';
import ScreeningRunController from '@/actions/App/Http/Controllers/ScreeningRunController';
import AddReferenceSourceForm from '@/components/AddReferenceSourceForm.vue';
import Heading from '@/components/Heading.vue';
import ReferenceSourceList from '@/components/ReferenceSourceList.vue';
import ScreeningRunStatus from '@/components/ScreeningRunStatus.vue';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/reference-sources';
import type { Option, ReferenceSource, ScreeningRun } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Data sources', href: index() }],
    },
});

const props = defineProps<{
    datasets: {
        key: string;
        label: string;
        publisher: string;
        use: string;
        url: string | null;
        stats: { label: string; value: number }[];
    }[];
    areas: {
        key: string;
        name: string;
        state: string;
        county_fips: string;
        screened_at: string | null;
        businesses_checked: number | null;
        flagged: number | null;
    }[];
    /** Screenings in progress, and recent failures for admins. */
    runs: ScreeningRun[];
    sources: ReferenceSource[];
    states: Option[];
    can: { manage: boolean; screen: boolean };
}>();

const now = useNow({ scheduler: (cb) => useIntervalFn(cb, 10000) });

const active = computed(() =>
    props.runs.filter(
        (run) => run.status === 'queued' || run.status === 'running',
    ),
);
const screeningKeys = computed(
    () => new Set(active.value.map((run) => `${run.state}|${run.county_fips}`)),
);

// Follow screenings as they run, and refresh the counts once when one finishes.
const poll = usePoll(5000, { only: ['runs'] }, { autoStart: false });

watch(
    () => active.value.length,
    (running, before) => {
        if (running) {
            poll.start();
        } else {
            poll.stop();
        }

        if (before !== undefined && running < before) {
            router.reload({ only: ['areas', 'datasets'] });
        }
    },
    { immediate: true },
);

const date = (value: string) =>
    new Date(value).toLocaleDateString(undefined, {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });
</script>

<template>
    <Head title="Data sources" />

    <div class="flex flex-1 flex-col gap-10 p-4 lg:max-w-5xl">
        <section class="space-y-4">
            <Heading
                title="Data sources"
                description="The public datasets Aletheia reads into its own records, and what each has contributed so far."
            />

            <ul class="grid gap-3 md:grid-cols-2">
                <li
                    v-for="dataset in datasets"
                    :key="dataset.key"
                    class="flex flex-col gap-3 rounded-xl border p-4"
                >
                    <div class="flex items-start gap-3">
                        <span
                            class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary"
                        >
                            <Database class="size-4" />
                        </span>
                        <div class="min-w-0">
                            <p class="font-medium">{{ dataset.label }}</p>
                            <p class="text-xs text-muted-foreground">
                                {{ dataset.publisher }}
                            </p>
                        </div>
                        <a
                            v-if="dataset.url"
                            :href="dataset.url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="ml-auto text-muted-foreground hover:text-foreground"
                            :aria-label="`${dataset.label} source`"
                        >
                            <ExternalLink class="size-4" />
                        </a>
                    </div>
                    <p class="text-sm text-muted-foreground">
                        {{ dataset.use }}
                    </p>
                    <dl class="mt-auto flex flex-wrap gap-x-6 gap-y-2">
                        <div v-for="stat in dataset.stats" :key="stat.label">
                            <dd class="text-lg font-semibold tabular-nums">
                                {{ stat.value.toLocaleString() }}
                            </dd>
                            <dt class="text-xs text-muted-foreground">
                                {{ stat.label }}
                            </dt>
                        </div>
                    </dl>
                </li>
            </ul>
        </section>

        <section class="space-y-3">
            <Heading
                variant="small"
                title="Screened counties"
                description="Screening reads every PPP loan and federal award in a county and keeps the businesses that match a pattern."
            />
            <ScreeningRunStatus
                v-for="run in runs"
                :key="run.id"
                :run="run"
                :now="now"
            />
            <div class="overflow-x-auto rounded-xl border">
                <table class="w-full text-sm">
                    <thead
                        class="bg-muted/50 text-left text-xs text-muted-foreground"
                    >
                        <tr>
                            <th class="p-3 font-medium">County</th>
                            <th class="p-3 font-medium">Screened</th>
                            <th class="p-3 text-right font-medium">
                                Businesses checked
                            </th>
                            <th class="p-3 text-right font-medium">Flagged</th>
                            <th v-if="can.screen" class="p-3">
                                <span class="sr-only">Screen</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-for="area in areas" :key="area.key">
                            <td class="p-3 font-medium">
                                {{ area.name }} County, {{ area.state }}
                            </td>
                            <td class="p-3">
                                <template v-if="area.screened_at">{{
                                    date(area.screened_at)
                                }}</template>
                                <span v-else class="text-muted-foreground"
                                    >Not yet</span
                                >
                            </td>
                            <td class="p-3 text-right tabular-nums">
                                {{
                                    area.businesses_checked?.toLocaleString() ??
                                    '—'
                                }}
                            </td>
                            <td class="p-3 text-right tabular-nums">
                                {{ area.flagged?.toLocaleString() ?? '—' }}
                            </td>
                            <td v-if="can.screen" class="p-3 text-right">
                                <Form
                                    v-if="area.screened_at"
                                    v-bind="ScreeningRunController.store.form()"
                                    :options="{ preserveScroll: true }"
                                    #default="{ processing }"
                                >
                                    <input
                                        type="hidden"
                                        name="state"
                                        :value="area.state"
                                    />
                                    <input
                                        type="hidden"
                                        name="county_fips"
                                        :value="area.county_fips"
                                    />
                                    <Button
                                        type="submit"
                                        variant="secondary"
                                        size="sm"
                                        :disabled="
                                            processing ||
                                            screeningKeys.has(area.key)
                                        "
                                    >
                                        <RefreshCw /> Screen again
                                    </Button>
                                </Form>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-if="can.screen" class="text-xs text-muted-foreground">
                To screen a new county, center the map on it and use
                <span class="font-medium"
                    >Screen the county at the map's center</span
                >
                on the Businesses tab. A county takes a few minutes and runs in
                the background.
            </p>
        </section>

        <section class="space-y-3">
            <Heading
                variant="small"
                title="Research links"
                description="Portals and record systems handed to every analysis and deep dive as starting points, so the AI uses them directly instead of searching for them. National ones go to every run, state ones to targets and businesses in that state. Links for a single target live on its page."
            />

            <details v-if="can.manage" class="rounded-xl border p-4">
                <summary
                    class="cursor-pointer text-sm font-medium text-primary hover:underline"
                >
                    Add a research link
                </summary>
                <AddReferenceSourceForm class="mt-4" :states="states" />
            </details>

            <ReferenceSourceList
                :sources="sources"
                :can-manage="can.manage"
                empty="No research links yet."
            />
        </section>
    </div>
</template>
