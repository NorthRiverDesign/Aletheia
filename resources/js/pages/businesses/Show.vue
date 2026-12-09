<script setup lang="ts">
import { Head, usePage, usePoll } from '@inertiajs/vue3';
import { Network, Plus } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import AddBusinessLinkForm from '@/components/AddBusinessLinkForm.vue';
import BusinessDeepDive from '@/components/BusinessDeepDive.vue';
import BusinessGraph from '@/components/BusinessGraph.vue';
import BusinessHero from '@/components/BusinessHero.vue';
import BusinessLeads from '@/components/BusinessLeads.vue';
import BusinessLinkList from '@/components/BusinessLinkList.vue';
import BusinessNetwork from '@/components/BusinessNetwork.vue';
import BusinessRecords from '@/components/BusinessRecords.vue';
import BusinessSignals from '@/components/BusinessSignals.vue';
import ProfileTabs from '@/components/ProfileTabs.vue';
import { Button } from '@/components/ui/button';
import { useBreadcrumbs } from '@/composables/useBreadcrumbs';
import { index as businessesIndex, show } from '@/routes/businesses';
import type {
    BusinessLeads as Leads,
    BusinessLink,
    BusinessMatches,
    BusinessProfile,
    DeepDive,
    LinkedBusiness,
    LinkKind,
    LiveAwards,
    Option,
    ScreeningRuleDetail,
} from '@/types';

const props = defineProps<{
    business: BusinessProfile;
    rules: ScreeningRuleDetail[];
    connections: BusinessMatches;
    target: { id: number; name: string; status: Option } | null;
    /** Reviewers only. */
    leads: Leads | null;
    /** Deferred: looked up live after the page loads; null for members, who see stored records only. */
    awards?: LiveAwards | null;
    links: BusinessLink[];
    /** Business ids of organizations Aletheia already holds, by link id. */
    held: Record<number, number>;
    linked: LinkedBusiness[];
    /** Reviewers only: the newest deep dive, or null before the first. */
    deepDive: DeepDive | null;
    kinds: Option<LinkKind>[];
    states: Option[];
    can: {
        investigate: boolean;
        analyze: boolean;
        research: boolean;
        addLink: boolean;
        reviewLinks: boolean;
    };
}>();

useBreadcrumbs(() => [
    { title: 'Businesses', href: businessesIndex() },
    { title: props.business.name, href: show(props.business.id) },
]);

const home = usePage().props.home;

type Tab = 'overview' | 'connections' | 'records' | 'leads';

const tab = ref<Tab>('overview');
const recording = ref(false);

// The same page component serves every business, so each one opens on its overview.
watch(
    () => props.business.id,
    () => {
        tab.value = 'overview';
        recording.value = false;
    },
);

const connectedCount = computed(
    () =>
        new Set([
            ...props.linked.map((other) => other.id),
            ...props.connections.same_address.map((other) => other.id),
            ...props.connections.same_name.map((other) => other.id),
        ]).size,
);
const hasBoard = computed(
    () => props.links.length > 0 || connectedCount.value > 0,
);
const recordCount = computed(
    () =>
        props.business.records.ppp.length +
        props.business.records.federal.length,
);
const leadCount = computed(() =>
    props.leads ? props.leads.target.length + props.leads.mentions.length : 0,
);

// Only tabs with something in them, or something to do there.
const tabs = computed(() =>
    [
        { value: 'overview' as const, label: 'Overview' },
        hasBoard.value || props.can.addLink
            ? {
                  value: 'connections' as const,
                  label: 'Connections',
                  count: connectedCount.value + props.links.length,
              }
            : null,
        recordCount.value || props.awards !== null
            ? {
                  value: 'records' as const,
                  label: 'Public records',
                  count: recordCount.value,
              }
            : null,
        leadCount.value || props.target
            ? {
                  value: 'leads' as const,
                  label: 'Leads',
                  count: leadCount.value,
              }
            : null,
    ].filter((item) => item !== null),
);

const center = computed(() => ({
    name: props.business.name,
    rules: props.business.flags.map((flag) => flag.rule),
    origin: props.business.origin.value,
}));

/** The research rail is for reviewers. */
const showResearch = computed(
    () => props.can.research || props.deepDive !== null,
);

function recordConnection() {
    tab.value = 'connections';
    recording.value = true;
}

// While research runs, follow it: its results and the connections they make appear on their own.
const researching = computed(() =>
    ['queued', 'running'].includes(props.deepDive?.status.value ?? ''),
);
const poll = usePoll(
    4000,
    { only: ['deepDive', 'links', 'held', 'linked'] },
    { autoStart: false },
);

watch(researching, (active) => (active ? poll.start() : poll.stop()), {
    immediate: true,
});
</script>

<template>
    <Head :title="business.name" />

    <div class="flex flex-1 flex-col gap-8 p-4 lg:p-6">
        <BusinessHero
            :business="business"
            :target="target"
            :deep-dive="deepDive"
            :connections="connectedCount"
            :can="can"
        />

        <div
            :class="
                showResearch
                    ? 'grid gap-8 lg:grid-cols-[minmax(0,1fr)_22rem] lg:items-start'
                    : 'grid gap-8 lg:max-w-4xl'
            "
        >
            <div class="min-w-0 space-y-6">
                <ProfileTabs
                    v-if="tabs.length > 1"
                    v-model="tab"
                    :tabs="tabs"
                    label="About this business"
                />

                <div
                    v-if="tab === 'overview'"
                    role="tabpanel"
                    class="space-y-10"
                >
                    <section
                        v-if="business.notes"
                        class="rounded-2xl bg-teal-50/70 p-5 ring-1 ring-teal-100 dark:bg-teal-950/30 dark:ring-teal-900/60"
                    >
                        <h2
                            class="text-sm font-medium text-teal-800 dark:text-teal-200"
                        >
                            {{
                                business.adder
                                    ? `Why ${business.adder} added it`
                                    : 'Why it was added'
                            }}
                        </h2>
                        <p class="mt-1 whitespace-pre-line">
                            {{ business.notes }}
                        </p>
                    </section>

                    <section v-if="business.flags.length" class="space-y-4">
                        <h2 class="text-lg font-semibold tracking-tight">
                            Why it stands out
                        </h2>
                        <BusinessSignals
                            :flags="business.flags"
                            :rules="rules"
                        />
                    </section>

                    <section v-if="hasBoard" class="space-y-4">
                        <div
                            class="flex flex-wrap items-baseline justify-between gap-2"
                        >
                            <h2 class="text-lg font-semibold tracking-tight">
                                Connection board
                            </h2>
                            <button
                                type="button"
                                class="text-sm font-medium text-primary hover:underline"
                                @click="tab = 'connections'"
                            >
                                See every connection
                            </button>
                        </div>
                        <BusinessGraph
                            :center="center"
                            :links="links"
                            :linked="linked"
                            :matches="connections"
                            compact
                        />
                    </section>

                    <section
                        v-else-if="can.research || can.addLink"
                        class="flex flex-col items-start gap-4 rounded-2xl border border-dashed p-6 sm:flex-row sm:items-center"
                    >
                        <span
                            class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-muted text-muted-foreground"
                            aria-hidden="true"
                        >
                            <Network class="size-6" />
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="font-medium">No connections yet</p>
                            <p class="text-sm text-muted-foreground">
                                {{
                                    can.research
                                        ? 'Start a deep dive to find the people, companies and addresses behind it, or record one you know of.'
                                        : 'Record a person, company or address from a public record, and it connects to every business that shares it.'
                                }}
                            </p>
                        </div>
                        <Button
                            v-if="can.addLink"
                            variant="secondary"
                            @click="recordConnection"
                        >
                            <Plus /> Record a connection
                        </Button>
                    </section>
                </div>

                <div
                    v-else-if="tab === 'connections'"
                    role="tabpanel"
                    class="space-y-10"
                >
                    <BusinessGraph
                        v-if="hasBoard"
                        :center="center"
                        :links="links"
                        :linked="linked"
                        :matches="connections"
                    />

                    <section v-if="connectedCount" class="space-y-3">
                        <h2 class="text-lg font-semibold tracking-tight">
                            Connected businesses
                        </h2>
                        <BusinessNetwork
                            :linked="linked"
                            :matches="connections"
                        />
                    </section>

                    <section v-if="links.length" class="space-y-3">
                        <h2 class="text-lg font-semibold tracking-tight">
                            People, organizations and addresses
                        </h2>
                        <BusinessLinkList
                            :links="links"
                            :held="held"
                            :can-review="can.reviewLinks"
                            :can-track="can.addLink"
                        />
                    </section>

                    <section v-if="can.addLink" class="space-y-3">
                        <Button
                            v-if="!recording"
                            variant="secondary"
                            @click="recording = true"
                        >
                            <Plus /> Record a connection
                        </Button>
                        <template v-else>
                            <h2 class="text-lg font-semibold tracking-tight">
                                Record a connection
                            </h2>
                            <AddBusinessLinkForm
                                :business-id="business.id"
                                :kinds="kinds"
                                :states="states"
                                :default-state="business.state || home.state"
                            />
                        </template>
                    </section>
                </div>

                <BusinessRecords
                    v-else-if="tab === 'records'"
                    role="tabpanel"
                    :business="business"
                    :awards="awards"
                />

                <BusinessLeads
                    v-else-if="tab === 'leads' && leads"
                    role="tabpanel"
                    :leads="leads"
                    :target="target"
                />
            </div>

            <aside v-if="showResearch" class="space-y-4 lg:sticky lg:top-4">
                <BusinessDeepDive :deep-dive="deepDive" />
            </aside>
        </div>
    </div>
</template>
