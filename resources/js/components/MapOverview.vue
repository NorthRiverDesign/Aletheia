<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import AnalysisList from '@/components/AnalysisList.vue';
import BusinessVoteButton from '@/components/BusinessVoteButton.vue';
import FindingList from '@/components/FindingList.vue';
import Heading from '@/components/Heading.vue';
import VoteButton from '@/components/VoteButton.vue';
import { plural } from '@/lib/mapPlaces';
import { show as showBusiness } from '@/routes/businesses';
import { index as analysesIndex } from '@/routes/analyses';
import { index as findingsIndex } from '@/routes/findings';
import {
    index as targetsIndex,
    show as showTarget,
    vote as voteTarget,
} from '@/routes/targets';
import {
    index as vectorsIndex,
    show as showVector,
    vote as voteVector,
} from '@/routes/vectors';
import type { PlatformOverview } from '@/types';

const props = defineProps<{
    /** Deferred: undefined until it has loaded. */
    overview?: PlatformOverview;
    reviewer: boolean;
}>();

const live = computed(() => {
    const live = props.overview?.live;

    if (!live) {
        return [];
    }

    return live.searches === null
        ? [`${plural(live.places, 'target')} on the map`]
        : [
              live.searches
                  ? `${plural(live.searches, 'search')} running at ${plural(live.searched_places ?? 0, 'place')}`
                  : 'No searches running',
              `${plural(live.new_leads ?? 0, 'new lead')} in the last 24 hours`,
          ];
});

const tiles = computed(() => {
    const stats = props.overview?.stats;

    if (!stats) {
        return [];
    }

    return [
        { label: 'Active vectors', value: stats.vectors, href: vectorsIndex() },
        { label: 'Active targets', value: stats.targets, href: targetsIndex() },
        {
            label: 'Suggestions to review',
            value: stats.proposals,
            href: vectorsIndex({ query: { status: 'proposed' } }),
        },
        ...(stats.pending_findings === null
            ? []
            : [
                  {
                      label: `Leads to review (${stats.high_risk_findings} high risk)`,
                      value: stats.pending_findings,
                      href: findingsIndex(),
                  },
              ]),
    ];
});
</script>

<template>
    <div
        v-if="!overview"
        class="space-y-3"
        aria-busy="true"
        aria-label="Loading the overview"
    >
        <div class="grid grid-cols-2 gap-3">
            <div
                v-for="tile in 4"
                :key="tile"
                class="h-20 animate-pulse rounded-xl bg-muted"
            />
        </div>
        <div class="h-32 animate-pulse rounded-xl bg-muted" />
        <div class="h-32 animate-pulse rounded-xl bg-muted" />
    </div>

    <div v-else class="space-y-6">
        <p class="text-sm text-muted-foreground">
            Contributors propose fraud patterns (vectors) and places to look
            (targets), members upvote what matters most, and AI cross-checks
            them into scored leads for human review.
        </p>

        <p class="flex flex-wrap gap-x-3 gap-y-1 text-sm">
            <span v-for="line in live" :key="line">{{ line }}</span>
        </p>

        <div class="grid grid-cols-2 gap-3">
            <Link
                v-for="tile in tiles"
                :key="tile.label"
                :href="tile.href"
                class="rounded-xl border p-3 transition-colors hover:bg-accent/50"
            >
                <div class="text-2xl font-semibold tabular-nums">
                    {{ tile.value }}
                </div>
                <div class="text-xs text-muted-foreground">
                    {{ tile.label }}
                </div>
            </Link>
        </div>

        <section class="space-y-3">
            <Heading
                variant="small"
                title="Proposed vectors"
                description="Upvote the patterns you want checked first."
            />
            <ul
                v-if="overview.proposedVectors.length"
                class="divide-y rounded-xl border"
            >
                <li
                    v-for="vector in overview.proposedVectors"
                    :key="vector.id"
                    class="flex items-center gap-3 p-3"
                >
                    <VoteButton
                        :href="voteVector(vector.id)"
                        :count="vector.votes_count"
                        :voted="vector.has_voted"
                    />
                    <Link
                        :href="showVector(vector.id)"
                        class="min-w-0 flex-1 hover:underline"
                    >
                        <div class="font-medium">{{ vector.title }}</div>
                        <div class="line-clamp-1 text-sm text-muted-foreground">
                            {{ vector.summary }}
                        </div>
                    </Link>
                </li>
            </ul>
            <p v-else class="text-sm text-muted-foreground">
                No open suggestions.
                <Link :href="vectorsIndex()" class="underline"
                    >Browse vectors</Link
                >.
            </p>
        </section>

        <section class="space-y-3">
            <Heading
                variant="small"
                title="Proposed targets"
                description="Upvote where the platform should look next."
            />
            <ul
                v-if="overview.proposedTargets.length"
                class="divide-y rounded-xl border"
            >
                <li
                    v-for="target in overview.proposedTargets"
                    :key="target.id"
                    class="flex items-center gap-3 p-3"
                >
                    <VoteButton
                        :href="voteTarget(target.id)"
                        :count="target.votes_count"
                        :voted="target.has_voted"
                    />
                    <Link
                        :href="showTarget(target.id)"
                        class="min-w-0 flex-1 hover:underline"
                    >
                        <div class="font-medium">{{ target.name }}</div>
                        <div class="text-sm text-muted-foreground">
                            {{ target.type.label
                            }}<template v-if="target.region">
                                · {{ target.region }}</template
                            >
                        </div>
                    </Link>
                </li>
            </ul>
            <p v-else class="text-sm text-muted-foreground">
                No open suggestions.
                <Link :href="targetsIndex()" class="underline"
                    >Browse targets</Link
                >.
            </p>
        </section>

        <section class="space-y-3">
            <Heading
                variant="small"
                title="Businesses members want checked"
                description="Flagged businesses with the most upvotes."
            />
            <ul
                v-if="overview.wantedBusinesses.length"
                class="divide-y rounded-xl border"
            >
                <li
                    v-for="business in overview.wantedBusinesses"
                    :key="business.id"
                    class="flex items-center gap-3 p-3"
                >
                    <BusinessVoteButton
                        :business-id="business.id"
                        :count="business.votes_count"
                        :voted="business.has_voted"
                    />
                    <Link
                        :href="showBusiness(business.id)"
                        class="min-w-0 flex-1 hover:underline"
                    >
                        <div class="truncate font-medium">
                            {{ business.name }}
                        </div>
                        <div class="truncate text-sm text-muted-foreground">
                            {{ business.city ?? business.address }},
                            {{ business.state }}
                        </div>
                    </Link>
                </li>
            </ul>
            <p v-else class="text-sm text-muted-foreground">
                No upvotes yet. Open the Businesses tab to back the ones worth a
                closer look.
            </p>
        </section>

        <template v-if="reviewer">
            <section class="space-y-3">
                <Heading
                    variant="small"
                    title="Highest-risk leads"
                    description="Pending review, highest score first."
                />
                <FindingList
                    :findings="overview.topFindings"
                    empty="No leads waiting for review."
                />
                <Link
                    :href="findingsIndex()"
                    class="text-sm underline underline-offset-4"
                    >Open the review queue</Link
                >
            </section>

            <section class="space-y-3">
                <Heading variant="small" title="Recent analyses" />
                <AnalysisList :analyses="overview.recentAnalyses" />
                <Link
                    :href="analysesIndex()"
                    class="text-sm underline underline-offset-4"
                    >Run an analysis</Link
                >
            </section>
        </template>
    </div>
</template>
