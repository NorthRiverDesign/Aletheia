<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import AddBusinessDialog from '@/components/AddBusinessDialog.vue';
import Heading from '@/components/Heading.vue';
import Pagination from '@/components/Pagination.vue';
import RiskScore from '@/components/RiskScore.vue';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { dollars, flagColor } from '@/lib/businesses';
import { index, show } from '@/routes/businesses';
import type { MapBusiness, Option, Paginated } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Businesses', href: index() }],
    },
});

const props = defineProps<{
    businesses: Paginated<MapBusiness>;
    filters: {
        search: string;
        state: string | null;
        rule: string | null;
        origin: string | null;
        /** Reviewers only: businesses with research nobody has checked. */
        unverified: boolean;
        sort: 'flags' | 'votes' | 'newest' | 'name';
    };
    rules: Option[];
    origins: Option[];
    states: Option[];
    can: { create: boolean; research: boolean };
}>();

const search = ref(props.filters.search);
const state = ref(props.filters.state ?? '');
const rule = ref(props.filters.rule ?? '');
const origin = ref(props.filters.origin ?? '');
const unverified = ref(props.filters.unverified);
const sort = ref(props.filters.sort);

function applyFilters(): void {
    router.get(
        index().url,
        {
            search: search.value || undefined,
            state: state.value || undefined,
            rule: rule.value || undefined,
            origin: origin.value || undefined,
            unverified: unverified.value ? 1 : undefined,
            sort: sort.value === 'flags' ? undefined : sort.value,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

watch([state, rule, origin, unverified, sort], applyFilters);

const ruleLabel = (value: string) =>
    props.rules.find((option) => option.value === value)?.label ?? value;

const researchLabel: Record<string, string> = {
    queued: 'Deep dive queued',
    running: 'Deep dive running',
    failed: 'Deep dive failed',
};
</script>

<template>
    <Head title="Businesses" />

    <div class="flex flex-1 flex-col gap-6 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                class="max-w-3xl"
                title="Businesses"
                description="Businesses flagged by public-record screening, added by members, or found by AI research. Open one to see who is behind it and what it connects to."
            />
            <AddBusinessDialog
                v-if="can.create"
                :states="states"
                :can-research="can.research"
            />
        </div>

        <form
            class="flex flex-col gap-2 lg:flex-row"
            @submit.prevent="applyFilters"
        >
            <Input
                v-model="search"
                type="search"
                placeholder="Search by name, address or city…"
                aria-label="Search businesses"
                class="lg:max-w-xs"
            />
            <NativeSelect
                v-model="rule"
                aria-label="Pattern"
                class="lg:max-w-64"
            >
                <option value="">Every pattern</option>
                <option
                    v-for="option in rules"
                    :key="option.value"
                    :value="option.value"
                >
                    {{ option.label }}
                </option>
            </NativeSelect>
            <NativeSelect
                v-model="origin"
                aria-label="How it was found"
                class="lg:max-w-52"
            >
                <option value="">However found</option>
                <option
                    v-for="option in origins"
                    :key="option.value"
                    :value="option.value"
                >
                    {{ option.label }}
                </option>
            </NativeSelect>
            <NativeSelect
                v-model="state"
                aria-label="State"
                class="lg:max-w-40"
            >
                <option value="">Every state</option>
                <option
                    v-for="option in states"
                    :key="option.value"
                    :value="option.value"
                >
                    {{ option.label }}
                </option>
            </NativeSelect>
            <label
                v-if="can.research"
                class="flex shrink-0 items-center gap-2 px-1 text-sm whitespace-nowrap"
            >
                <input
                    v-model="unverified"
                    type="checkbox"
                    class="size-4 accent-primary"
                />
                Needs verification
            </label>
            <NativeSelect v-model="sort" aria-label="Sort" class="lg:max-w-40">
                <option value="flags">Most flagged</option>
                <option value="votes">Most votes</option>
                <option value="newest">Newest</option>
                <option value="name">Name</option>
            </NativeSelect>
        </form>

        <div
            v-if="businesses.data.length"
            class="overflow-x-auto rounded-xl border"
        >
            <table class="w-full text-sm">
                <thead
                    class="bg-muted/50 text-left text-xs text-muted-foreground"
                >
                    <tr>
                        <th class="p-3 font-medium">Business</th>
                        <th class="p-3 font-medium">Why it's here</th>
                        <th class="p-3 text-right font-medium">PPP</th>
                        <th class="p-3 text-right font-medium">Federal</th>
                        <th class="p-3 text-right font-medium">Votes</th>
                        <th v-if="can.research" class="p-3 font-medium">
                            <span class="sr-only">Research</span>
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <tr
                        v-for="business in businesses.data"
                        :key="business.id"
                        class="align-top"
                    >
                        <td class="max-w-80 p-3">
                            <span class="flex items-center gap-2">
                                <span
                                    class="size-2.5 shrink-0 rounded-full"
                                    :style="{
                                        backgroundColor: flagColor(
                                            business.flags.length,
                                        ),
                                    }"
                                />
                                <Link
                                    :href="show(business.id)"
                                    class="truncate font-medium hover:underline"
                                >
                                    {{ business.name }}
                                </Link>
                            </span>
                            <span
                                class="block truncate pl-4.5 text-xs text-muted-foreground"
                            >
                                {{ business.address
                                }}{{
                                    business.city ? `, ${business.city}` : ''
                                }}, {{ business.state }}
                            </span>
                        </td>
                        <td class="p-3">
                            <ul
                                v-if="business.flags.length"
                                class="flex flex-wrap gap-1"
                            >
                                <li
                                    v-for="flag in business.flags"
                                    :key="flag.rule"
                                    class="rounded-md bg-violet-50 px-1.5 py-0.5 text-xs text-violet-800 dark:bg-violet-950 dark:text-violet-200"
                                >
                                    {{ ruleLabel(flag.rule) }}
                                </li>
                            </ul>
                            <span
                                v-else
                                class="text-xs text-muted-foreground"
                                >{{ business.origin.label }}</span
                            >
                        </td>
                        <td class="p-3 text-right tabular-nums">
                            {{
                                business.ppp_cents
                                    ? dollars(business.ppp_cents)
                                    : '—'
                            }}
                        </td>
                        <td class="p-3 text-right tabular-nums">
                            {{
                                business.federal_cents
                                    ? dollars(business.federal_cents)
                                    : '—'
                            }}
                        </td>
                        <td class="p-3 text-right tabular-nums">
                            {{ business.votes_count }}
                        </td>
                        <td v-if="can.research" class="p-3">
                            <RiskScore
                                v-if="
                                    business.deep_dive?.status ===
                                        'completed' &&
                                    business.deep_dive.risk_score !== null
                                "
                                :score="business.deep_dive.risk_score"
                            />
                            <span
                                v-else-if="business.deep_dive"
                                class="text-xs whitespace-nowrap text-muted-foreground"
                                >{{
                                    researchLabel[business.deep_dive.status]
                                }}</span
                            >
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p
            v-else
            class="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground"
        >
            No businesses match.
            <template v-if="can.create">
                Add one with <span class="font-medium">Add a business</span>.
            </template>
        </p>

        <Pagination :paginator="businesses" />
    </div>
</template>
