<script setup lang="ts">
import { Form, Link } from '@inertiajs/vue3';
import { MapPin, Search, ShieldAlert } from '@lucide/vue';
import { computed } from 'vue';
import BusinessController from '@/actions/App/Http/Controllers/BusinessController';
import BusinessMark from '@/components/BusinessMark.vue';
import BusinessMiniMap from '@/components/BusinessMiniMap.vue';
import BusinessVoteButton from '@/components/BusinessVoteButton.vue';
import DeepDiveButton from '@/components/DeepDiveButton.vue';
import RiskScore from '@/components/RiskScore.vue';
import { Button } from '@/components/ui/button';
import { dollars } from '@/lib/businesses';
import { plural } from '@/lib/mapPlaces';
import { map } from '@/routes';
import { show as showTarget } from '@/routes/targets';
import type { BusinessProfile, DeepDive, Option } from '@/types';

/** The top of a business's page: who and where it is, the money involved, and what to do next. */
const props = defineProps<{
    business: BusinessProfile;
    target: { id: number; name: string; status: Option } | null;
    deepDive: DeepDive | null;
    connections: number;
    can: {
        investigate: boolean;
        analyze: boolean;
        research: boolean;
    };
}>();

const rules = computed(() => props.business.flags.map((flag) => flag.rule));

/** Why it is in Aletheia, in a few words. */
const standing = computed(() => {
    const flags = props.business.flags.length;

    if (flags) {
        return flags === 1
            ? 'Flagged for one pattern'
            : `Flagged for ${flags} patterns`;
    }

    if (props.business.origin.value === 'member') {
        return props.business.adder
            ? `Added by ${props.business.adder}`
            : 'Added by a member';
    }

    return props.business.origin.value === 'research'
        ? 'Found by AI research'
        : 'Kept for its investigation';
});

const figures = computed(() =>
    [
        props.business.ppp_loans
            ? {
                  value: dollars(props.business.ppp_cents),
                  label: `in ${plural(props.business.ppp_loans, 'PPP loan')}`,
              }
            : null,
        props.business.federal_cents
            ? {
                  value: dollars(props.business.federal_cents),
                  label: 'in federal awards',
              }
            : null,
        props.connections
            ? {
                  value: String(props.connections),
                  label:
                      props.connections === 1
                          ? 'connected business'
                          : 'connected businesses',
              }
            : null,
    ].filter((figure) => figure !== null),
);

const risk = computed(() =>
    props.deepDive?.status.value === 'completed'
        ? props.deepDive.risk_score
        : null,
);

const placed = computed(
    () => props.business.latitude !== null && props.business.longitude !== null,
);
</script>

<template>
    <section
        class="overflow-hidden rounded-2xl bg-card ring-1 ring-border"
        aria-labelledby="business-name"
    >
        <div
            :class="
                placed
                    ? 'grid md:grid-cols-[minmax(0,1fr)_16rem] lg:grid-cols-[minmax(0,1fr)_20rem]'
                    : ''
            "
        >
            <div class="space-y-6 p-6 lg:p-8">
                <div class="flex items-start gap-4">
                    <BusinessMark
                        :rules="rules"
                        :origin="business.origin.value"
                        size="lg"
                    />
                    <div class="min-w-0 space-y-1">
                        <p
                            class="text-sm font-medium"
                            :class="
                                business.flags.length
                                    ? 'text-violet-700 dark:text-violet-300'
                                    : 'text-teal-700 dark:text-teal-300'
                            "
                        >
                            {{ standing }}
                        </p>
                        <h1
                            id="business-name"
                            class="text-3xl leading-tight font-semibold tracking-tight text-balance"
                        >
                            {{ business.name }}
                        </h1>
                        <p class="text-muted-foreground">
                            {{ business.address
                            }}{{ business.city ? `, ${business.city}` : '' }},
                            {{ business.state }} {{ business.zip5 }}
                        </p>
                    </div>
                </div>

                <dl
                    v-if="figures.length || risk !== null"
                    class="flex flex-wrap gap-x-10 gap-y-4"
                >
                    <div v-for="figure in figures" :key="figure.label">
                        <dd
                            class="text-2xl font-semibold tracking-tight tabular-nums"
                        >
                            {{ figure.value }}
                        </dd>
                        <dt class="text-sm text-muted-foreground">
                            {{ figure.label }}
                        </dt>
                    </div>
                    <div v-if="risk !== null">
                        <dd class="flex h-8 items-center">
                            <RiskScore :score="risk" size="lg" />
                        </dd>
                        <dt class="text-sm text-muted-foreground">
                            AI research risk
                        </dt>
                    </div>
                </dl>

                <div class="flex flex-wrap items-center gap-3">
                    <DeepDiveButton
                        v-if="can.research"
                        :business-id="business.id"
                        :deep-dive="deepDive"
                    />
                    <Button v-if="target" variant="secondary" as-child>
                        <Link :href="showTarget(target.id)">Open target</Link>
                    </Button>
                    <Form
                        v-else-if="can.investigate"
                        v-bind="
                            BusinessController.investigate.form(business.id)
                        "
                        #default="{ processing }"
                    >
                        <Button
                            type="submit"
                            variant="secondary"
                            :disabled="processing"
                        >
                            <Search />
                            {{
                                can.analyze
                                    ? 'Run vector analyses'
                                    : 'Propose as a target'
                            }}
                        </Button>
                    </Form>
                    <BusinessVoteButton
                        :business-id="business.id"
                        :count="business.votes_count"
                        :voted="business.has_voted"
                    />
                </div>

                <p
                    class="flex items-center gap-2 text-xs text-muted-foreground"
                >
                    <ShieldAlert class="size-3.5 shrink-0" />
                    Flags, research and connections are reasons to look closer,
                    not findings. Check the records before drawing conclusions.
                </p>
            </div>

            <div
                v-if="placed"
                class="relative min-h-48 border-t md:border-t-0 md:border-l"
            >
                <BusinessMiniMap
                    :latitude="business.latitude!"
                    :longitude="business.longitude!"
                    :rules="rules"
                    :origin="business.origin.value"
                />
                <Link
                    :href="
                        map({
                            query: {
                                business: business.id,
                                at: `${business.latitude},${business.longitude}`,
                            },
                        })
                    "
                    class="absolute right-3 bottom-3 z-10 inline-flex items-center gap-1.5 rounded-lg bg-background/95 px-3 py-1.5 text-sm font-medium shadow ring-1 ring-border backdrop-blur hover:bg-background"
                >
                    <MapPin class="size-4" /> Open on the map
                </Link>
            </div>
        </div>
    </section>
</template>
