<script setup lang="ts">
import { ExternalLink } from '@lucide/vue';
import { dollars, usaspendingUrl } from '@/lib/businesses';
import type { BusinessProfile, LiveAwards } from '@/types';

/** The public records a business's flags rest on, and awards to its name looked up live. */
defineProps<{
    business: BusinessProfile;
    /** Undefined until the live lookup arrives; null when the viewer doesn't get live lookups. */
    awards?: LiveAwards | null;
}>();

/** SBA dates are kept as given when they aren't in a known format. */
const date = (value: string) =>
    /^\d{4}-\d{2}-\d{2}$/.test(value)
        ? new Date(`${value}T00:00:00`).toLocaleDateString(undefined, {
              month: 'short',
              day: 'numeric',
              year: 'numeric',
          })
        : value;
</script>

<template>
    <div class="space-y-8">
        <section v-if="business.records.ppp.length" class="space-y-3">
            <div class="flex items-baseline justify-between gap-3">
                <h3 class="font-medium">Paycheck Protection Program loans</h3>
                <a
                    href="https://data.sba.gov/dataset/ppp-foia"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex items-center gap-1 text-xs text-muted-foreground hover:text-foreground"
                >
                    SBA data <ExternalLink class="size-3" />
                </a>
            </div>
            <div class="overflow-x-auto rounded-xl ring-1 ring-border">
                <table class="w-full text-sm">
                    <thead
                        class="bg-muted/50 text-left text-xs text-muted-foreground"
                    >
                        <tr>
                            <th class="px-4 py-2.5 font-medium">Loan</th>
                            <th class="px-4 py-2.5 font-medium">Approved</th>
                            <th class="px-4 py-2.5 text-right font-medium">
                                Amount
                            </th>
                            <th class="px-4 py-2.5 text-right font-medium">
                                Jobs
                            </th>
                            <th class="px-4 py-2.5 text-right font-medium">
                                Forgiven
                            </th>
                            <th class="px-4 py-2.5 font-medium">Lender</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr
                            v-for="loan in business.records.ppp"
                            :key="loan.loan"
                        >
                            <td class="px-4 py-3 tabular-nums">
                                {{ loan.loan }}
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >{{
                                        loan.draw === 'first'
                                            ? 'First draw'
                                            : 'Second draw'
                                    }}</span
                                >
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                {{ date(loan.approved) }}
                            </td>
                            <td
                                class="px-4 py-3 text-right font-medium tabular-nums"
                            >
                                {{ dollars(loan.amount_cents) }}
                            </td>
                            <td class="px-4 py-3 text-right tabular-nums">
                                {{ loan.jobs ?? '—' }}
                            </td>
                            <td class="px-4 py-3 text-right tabular-nums">
                                {{
                                    loan.forgiven_cents !== null
                                        ? dollars(loan.forgiven_cents)
                                        : '—'
                                }}
                            </td>
                            <td class="px-4 py-3">{{ loan.lender }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section v-if="business.records.federal.length" class="space-y-3">
            <h3 class="font-medium">Federal contracts and grants</h3>
            <ul class="divide-y rounded-xl ring-1 ring-border">
                <li
                    v-for="award in business.records.federal"
                    :key="`${award.recipient_id}-${award.kind}`"
                    class="flex items-center justify-between gap-3 px-4 py-3 text-sm"
                >
                    <span class="capitalize">{{ award.kind }}</span>
                    <span class="flex items-center gap-4">
                        <span class="font-medium tabular-nums">{{
                            dollars(award.amount_cents)
                        }}</span>
                        <a
                            :href="usaspendingUrl(award.recipient_id)"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex items-center gap-1 text-xs text-muted-foreground hover:text-foreground"
                        >
                            USAspending <ExternalLink class="size-3" />
                        </a>
                    </span>
                </li>
            </ul>
        </section>

        <section v-if="awards !== null" class="space-y-3">
            <h3 class="font-medium">
                Federal awards to this name in {{ business.state }}
            </h3>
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
                None in the last five years.
            </p>
            <ul v-else class="divide-y rounded-xl ring-1 ring-border">
                <li
                    v-for="award in awards.awards"
                    :key="`${award.recipient_id}-${award.kind}`"
                    class="flex items-center justify-between gap-3 px-4 py-3 text-sm"
                >
                    <a
                        :href="usaspendingUrl(award.recipient_id)"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex min-w-0 items-center gap-1 hover:underline"
                    >
                        <span class="truncate">{{ award.name }}</span>
                        <ExternalLink class="size-3 shrink-0" />
                    </a>
                    <span class="shrink-0 text-muted-foreground"
                        ><span class="capitalize">{{ award.kind }}</span>,
                        <span
                            class="font-medium text-foreground tabular-nums"
                            >{{ dollars(award.amount_cents) }}</span
                        ></span
                    >
                </li>
            </ul>
        </section>
    </div>
</template>
