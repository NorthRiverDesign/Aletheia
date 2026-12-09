<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { ExternalLink, Search, ShieldAlert } from '@lucide/vue';
import { computed } from 'vue';
import BusinessController from '@/actions/App/Http/Controllers/BusinessController';
import BusinessConnectionList from '@/components/BusinessConnectionList.vue';
import BusinessVoteButton from '@/components/BusinessVoteButton.vue';
import Heading from '@/components/Heading.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { dollars, ruleDetail, usaspendingUrl } from '@/lib/businesses';
import { map } from '@/routes';
import { show as showTarget } from '@/routes/targets';
import type { BusinessProfile, Option, ScreeningRuleDetail } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Map', href: map() }],
    },
});

type Lead = { id: number; title: string; risk_score: number };

const props = defineProps<{
    business: BusinessProfile;
    rules: ScreeningRuleDetail[];
    connections: {
        same_address: { id: number; name: string }[];
        same_name: {
            id: number;
            name: string;
            address: string;
            city: string | null;
        }[];
    };
    target: { id: number; name: string; status: Option } | null;
    /** Reviewers only. */
    leads: {
        target: Lead[];
        mentions: (Lead & { target: string | null })[];
    } | null;
    /** Deferred: looked up live after the page loads; null for members, who see stored records only. */
    awards?: {
        status: 'loaded' | 'failed';
        awards: {
            recipient_id: string;
            name: string;
            kind: string;
            amount_cents: number;
        }[];
    } | null;
    can: { investigate: boolean; analyze: boolean };
}>();

/** Other PPP borrowers at the address, kept with the shared-address flag. */
const sharedNames = computed(
    () =>
        props.business.flags.find(
            (flag) =>
                flag.rule === 'shared_borrower_address' ||
                flag.rule === 'shared_contractor_address',
        )?.facts ?? [],
);

const date = (value: string) =>
    new Date(value).toLocaleDateString(undefined, {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });
</script>

<template>
    <Head :title="business.name" />

    <div class="flex flex-1 flex-col gap-8 p-4 lg:max-w-4xl">
        <header class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0 space-y-1">
                <h1 class="text-2xl font-semibold tracking-tight">
                    {{ business.name }}
                </h1>
                <p class="text-muted-foreground">
                    {{ business.address
                    }}{{ business.city ? `, ${business.city}` : '' }},
                    {{ business.state }}
                    {{ business.zip5 }}
                </p>
                <p class="text-xs text-muted-foreground">
                    Screened {{ date(business.screened_at) }}
                </p>
            </div>
            <div class="flex items-center gap-3">
                <BusinessVoteButton
                    :business-id="business.id"
                    :count="business.votes_count"
                    :voted="business.has_voted"
                />
                <Link
                    v-if="target"
                    :href="showTarget(target.id)"
                    class="inline-flex h-9 items-center rounded-md bg-primary px-4 text-sm font-medium text-primary-foreground hover:bg-primary/90"
                >
                    Open target
                </Link>
                <Form
                    v-else-if="can.investigate"
                    v-bind="BusinessController.investigate.form(business.id)"
                    #default="{ processing }"
                >
                    <Button type="submit" :disabled="processing">
                        <Search />
                        {{
                            can.analyze ? 'Investigate' : 'Propose as a target'
                        }}
                    </Button>
                </Form>
            </div>
        </header>

        <Alert>
            <ShieldAlert />
            <AlertTitle>Flags, not findings</AlertTitle>
            <AlertDescription>
                These are patterns in public records worth a closer look. Most
                have an innocent explanation. Check the records themselves
                before drawing any conclusion, and never accuse anyone on the
                strength of a flag.
            </AlertDescription>
        </Alert>

        <section class="space-y-3">
            <Heading variant="small" title="Why it is flagged" />
            <p
                v-if="!business.flags.length"
                class="text-sm text-muted-foreground"
            >
                It no longer matches a pattern, and is kept because it is being
                investigated.
            </p>
            <ul class="space-y-4">
                <li
                    v-for="flag in business.flags"
                    :key="flag.rule"
                    class="space-y-1 rounded-xl border p-4"
                >
                    <p class="font-medium">
                        {{ ruleDetail(rules, flag.rule)?.label ?? flag.rule }}
                    </p>
                    <ul class="list-disc space-y-0.5 pl-5 text-sm">
                        <li v-for="fact in flag.facts" :key="fact">
                            {{ fact }}
                        </li>
                    </ul>
                    <p class="text-sm text-muted-foreground">
                        {{ ruleDetail(rules, flag.rule)?.explanation }}
                    </p>
                    <p
                        v-if="ruleDetail(rules, flag.rule)"
                        class="text-xs text-muted-foreground"
                    >
                        Relates to the vector
                        <span class="font-medium text-foreground">{{
                            ruleDetail(rules, flag.rule)!.vector
                        }}</span>
                    </p>
                </li>
            </ul>
        </section>

        <section class="space-y-3">
            <Heading
                variant="small"
                title="Public records"
                description="The facts the flags rest on, from SBA's PPP loan data and USAspending.gov."
            />
            <div
                v-if="business.records.ppp.length"
                class="overflow-x-auto rounded-xl border"
            >
                <table class="w-full text-sm">
                    <thead
                        class="bg-muted/50 text-left text-xs text-muted-foreground"
                    >
                        <tr>
                            <th class="p-3 font-medium">PPP loan</th>
                            <th class="p-3 font-medium">Approved</th>
                            <th class="p-3 text-right font-medium">Amount</th>
                            <th class="p-3 text-right font-medium">Jobs</th>
                            <th class="p-3 text-right font-medium">Forgiven</th>
                            <th class="p-3 font-medium">Lender</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr
                            v-for="loan in business.records.ppp"
                            :key="loan.loan"
                        >
                            <td class="p-3 tabular-nums">
                                {{ loan.loan }}
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >{{ loan.draw }} draw</span
                                >
                            </td>
                            <td class="p-3 tabular-nums">
                                {{ loan.approved }}
                            </td>
                            <td class="p-3 text-right tabular-nums">
                                {{ dollars(loan.amount_cents) }}
                            </td>
                            <td class="p-3 text-right tabular-nums">
                                {{ loan.jobs ?? '—' }}
                            </td>
                            <td class="p-3 text-right tabular-nums">
                                {{
                                    loan.forgiven_cents !== null
                                        ? dollars(loan.forgiven_cents)
                                        : '—'
                                }}
                            </td>
                            <td class="p-3">{{ loan.lender }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <ul
                v-if="business.records.federal.length"
                class="divide-y rounded-xl border"
            >
                <li
                    v-for="award in business.records.federal"
                    :key="`${award.recipient_id}-${award.kind}`"
                    class="flex items-center justify-between gap-3 p-3 text-sm"
                >
                    <span
                        >Federal {{ award.kind }}:
                        {{ dollars(award.amount_cents) }}</span
                    >
                    <a
                        :href="usaspendingUrl(award.recipient_id)"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex items-center gap-1 font-medium text-primary hover:underline"
                    >
                        USAspending <ExternalLink class="size-3" />
                    </a>
                </li>
            </ul>
            <a
                v-if="business.records.ppp.length"
                href="https://data.sba.gov/dataset/ppp-foia"
                target="_blank"
                rel="noopener noreferrer"
                class="inline-flex items-center gap-1 text-sm text-primary hover:underline"
            >
                SBA PPP loan data <ExternalLink class="size-3" />
            </a>
        </section>

        <BusinessConnectionList
            :business="business"
            :connections="connections"
            :shared-names="sharedNames"
            :target="target"
            :leads="leads"
            :awards="awards"
        />
    </div>
</template>
