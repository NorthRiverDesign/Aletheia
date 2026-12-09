<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ExternalLink } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import RiskScore from '@/components/RiskScore.vue';
import { dollars, usaspendingUrl } from '@/lib/businesses';
import { show as showBusiness } from '@/routes/businesses';
import { show as showFinding } from '@/routes/findings';
import { show as showTarget } from '@/routes/targets';
import type { BusinessProfile, Option } from '@/types';

type Lead = { id: number; title: string; risk_score: number };

/** What a flagged business is linked to: other flagged businesses, live award records and leads. */
defineProps<{
    business: BusinessProfile;
    connections: {
        same_address: { id: number; name: string }[];
        same_name: {
            id: number;
            name: string;
            address: string;
            city: string | null;
        }[];
    };
    /** The shared-address facts from the business's flags. */
    sharedNames: string[];
    target: { id: number; name: string; status: Option } | null;
    /** Reviewers only. */
    leads: {
        target: Lead[];
        mentions: (Lead & { target: string | null })[];
    } | null;
    /** Undefined until the live lookup arrives; null when the viewer doesn't get live lookups. */
    awards?: {
        status: 'loaded' | 'failed';
        awards: {
            recipient_id: string;
            name: string;
            kind: string;
            amount_cents: number;
        }[];
    } | null;
}>();
</script>

<template>
    <section class="space-y-4">
        <Heading
            variant="small"
            title="Matches in records and leads"
            description="Other businesses at the same address or with the same name, the leads already found, and live public records."
        />

        <div class="space-y-1">
            <p class="text-sm font-medium">At the same address</p>
            <p
                v-for="fact in connections.same_address.length
                    ? []
                    : sharedNames"
                :key="fact"
                class="text-sm"
            >
                {{ fact }}
            </p>
            <ul
                v-if="connections.same_address.length"
                class="flex flex-wrap gap-1.5"
            >
                <li v-for="other in connections.same_address" :key="other.id">
                    <Link
                        :href="showBusiness(other.id)"
                        class="rounded-md bg-muted px-2 py-0.5 text-sm hover:bg-accent"
                    >
                        {{ other.name }}
                    </Link>
                </li>
            </ul>
            <p
                v-else-if="!sharedNames.length"
                class="text-sm text-muted-foreground"
            >
                No other flagged business here.
            </p>
        </div>

        <div v-if="connections.same_name.length" class="space-y-1">
            <p class="text-sm font-medium">The same name at other addresses</p>
            <ul class="space-y-1 text-sm">
                <li v-for="other in connections.same_name" :key="other.id">
                    <Link
                        :href="showBusiness(other.id)"
                        class="text-primary hover:underline"
                    >
                        {{ other.name }}
                    </Link>
                    <span class="text-muted-foreground">
                        · {{ other.address
                        }}{{ other.city ? `, ${other.city}` : '' }}</span
                    >
                </li>
            </ul>
        </div>

        <div v-if="awards !== null" class="space-y-1">
            <p class="text-sm font-medium">
                Federal awards to this name in {{ business.state }}
            </p>
            <div
                v-if="!awards"
                class="space-y-2"
                aria-busy="true"
                aria-label="Looking up federal awards"
            >
                <div class="h-4 w-2/3 animate-pulse rounded bg-muted" />
                <div class="h-4 w-1/2 animate-pulse rounded bg-muted" />
            </div>
            <p
                v-else-if="awards.status === 'failed'"
                role="alert"
                class="text-sm text-destructive"
            >
                USAspending didn't answer. Reload the page to try again.
            </p>
            <p
                v-else-if="!awards.awards.length"
                class="text-sm text-muted-foreground"
            >
                None found in the last five years.
            </p>
            <ul v-else class="space-y-1 text-sm">
                <li
                    v-for="award in awards.awards"
                    :key="`${award.recipient_id}-${award.kind}`"
                >
                    <a
                        :href="usaspendingUrl(award.recipient_id)"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex items-center gap-1 text-primary hover:underline"
                    >
                        {{ award.name }} <ExternalLink class="size-3" />
                    </a>
                    <span class="text-muted-foreground">
                        · {{ award.kind }} ·
                        {{ dollars(award.amount_cents) }}</span
                    >
                </li>
            </ul>
        </div>

        <div v-if="target" class="space-y-1">
            <p class="text-sm font-medium">Investigation</p>
            <p class="text-sm">
                <Link
                    :href="showTarget(target.id)"
                    class="text-primary hover:underline"
                    >{{ target.name }}</Link
                >
                <span class="text-muted-foreground">
                    · {{ target.status.label }} target</span
                >
            </p>
        </div>

        <template v-if="leads">
            <div class="space-y-1">
                <p class="text-sm font-medium">Open leads on its target</p>
                <p
                    v-if="!leads.target.length"
                    class="text-sm text-muted-foreground"
                >
                    None yet.
                </p>
                <ul v-else class="divide-y rounded-xl border">
                    <li
                        v-for="lead in leads.target"
                        :key="lead.id"
                        class="flex items-center gap-3 p-3"
                    >
                        <Link
                            :href="showFinding(lead.id)"
                            class="min-w-0 flex-1 truncate text-sm hover:underline"
                        >
                            {{ lead.title }}
                        </Link>
                        <RiskScore :score="lead.risk_score" />
                    </li>
                </ul>
            </div>
            <div class="space-y-1">
                <p class="text-sm font-medium">Leads elsewhere that name it</p>
                <p
                    v-if="!leads.mentions.length"
                    class="text-sm text-muted-foreground"
                >
                    None.
                </p>
                <ul v-else class="divide-y rounded-xl border">
                    <li
                        v-for="lead in leads.mentions"
                        :key="lead.id"
                        class="flex items-center gap-3 p-3"
                    >
                        <div class="min-w-0 flex-1">
                            <Link
                                :href="showFinding(lead.id)"
                                class="block truncate text-sm hover:underline"
                            >
                                {{ lead.title }}
                            </Link>
                            <span
                                v-if="lead.target"
                                class="text-xs text-muted-foreground"
                                >{{ lead.target }}</span
                            >
                        </div>
                        <RiskScore :score="lead.risk_score" />
                    </li>
                </ul>
            </div>
        </template>
    </section>
</template>
