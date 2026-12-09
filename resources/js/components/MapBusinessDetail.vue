<script setup lang="ts">
import { Form, Link } from '@inertiajs/vue3';
import { Search, Sparkles, X } from '@lucide/vue';
import BusinessController from '@/actions/App/Http/Controllers/BusinessController';
import DeepDiveController from '@/actions/App/Http/Controllers/DeepDiveController';
import BusinessMark from '@/components/BusinessMark.vue';
import BusinessVoteButton from '@/components/BusinessVoteButton.vue';
import { Button } from '@/components/ui/button';
import { dollars, ruleDetail, ruleIcon } from '@/lib/businesses';
import { show as showBusiness } from '@/routes/businesses';
import { show as showTarget } from '@/routes/targets';
import type { MapBusiness, ScreeningRuleDetail } from '@/types';

const props = defineProps<{
    business: MapBusiness;
    /** Other flagged businesses at the same point. */
    neighbors: MapBusiness[];
    rules: ScreeningRuleDetail[];
    /** Contributors and admins can make the business a target; members vote. */
    canPropose: boolean;
    /** Admins' investigations also start analyses, and admins start deep dives. */
    canAnalyze: boolean;
}>();

const emit = defineEmits<{
    voted: [];
    select: [id: number];
    close: [];
}>();
</script>

<template>
    <section
        class="space-y-4 rounded-xl border p-4"
        aria-label="Selected business"
    >
        <header class="flex items-start gap-3">
            <BusinessMark
                size="md"
                :rules="business.flags.map((flag) => flag.rule)"
                :origin="business.origin.value"
            />
            <div class="min-w-0 flex-1">
                <h2 class="font-semibold">{{ business.name }}</h2>
                <p class="text-sm text-muted-foreground">
                    {{ business.address
                    }}{{ business.city ? `, ${business.city}` : '' }},
                    {{ business.state }} {{ business.zip5 }}
                </p>
            </div>
            <button
                type="button"
                class="-m-1 rounded-md p-1 text-muted-foreground hover:bg-accent hover:text-foreground"
                aria-label="Close business"
                @click="emit('close')"
            >
                <X class="size-4" />
            </button>
        </header>

        <p v-if="!business.flags.length" class="text-sm text-muted-foreground">
            {{ business.origin.label }}. Not flagged by screening.
        </p>

        <ul v-else class="space-y-3">
            <li
                v-for="flag in business.flags"
                :key="flag.rule"
                class="space-y-1"
            >
                <p class="flex items-center gap-2 text-sm font-medium">
                    <component
                        :is="ruleIcon(flag.rule)"
                        class="size-4 shrink-0 text-violet-600 dark:text-violet-400"
                    />
                    {{ ruleDetail(rules, flag.rule)?.label ?? flag.rule }}
                </p>
                <ul class="space-y-0.5 pl-6 text-sm">
                    <li v-for="fact in flag.facts" :key="fact">{{ fact }}</li>
                </ul>
                <details
                    v-if="ruleDetail(rules, flag.rule)"
                    class="pl-6 text-xs text-muted-foreground"
                >
                    <summary class="w-fit cursor-pointer hover:text-foreground">
                        About this pattern
                    </summary>
                    <p class="mt-1">
                        {{ ruleDetail(rules, flag.rule)!.explanation }}
                    </p>
                </details>
            </li>
        </ul>

        <dl class="grid grid-cols-2 gap-3 text-sm">
            <div>
                <dt class="text-xs text-muted-foreground">PPP loans</dt>
                <dd class="font-medium tabular-nums">
                    {{
                        business.ppp_loans
                            ? `${business.ppp_loans} · ${dollars(business.ppp_cents)}`
                            : 'None'
                    }}
                </dd>
            </div>
            <div>
                <dt class="text-xs text-muted-foreground">Federal awards</dt>
                <dd class="font-medium tabular-nums">
                    {{
                        business.federal_cents
                            ? dollars(business.federal_cents)
                            : 'None'
                    }}
                </dd>
            </div>
        </dl>

        <div v-if="neighbors.length" class="space-y-1">
            <p class="text-xs text-muted-foreground">
                Also flagged at this spot
            </p>
            <ul class="flex flex-wrap gap-1.5">
                <li v-for="neighbor in neighbors" :key="neighbor.id">
                    <button
                        type="button"
                        class="rounded-md bg-muted px-2 py-0.5 text-xs font-medium hover:bg-accent"
                        @click="emit('select', neighbor.id)"
                    >
                        {{ neighbor.name }}
                    </button>
                </li>
            </ul>
        </div>

        <div class="flex flex-wrap items-center gap-2 border-t pt-3">
            <BusinessVoteButton
                :business-id="business.id"
                :count="business.votes_count"
                :voted="business.has_voted"
                @voted="emit('voted')"
            />
            <Link
                v-if="business.target_id"
                :href="showTarget(business.target_id)"
                class="text-sm font-medium text-primary hover:underline"
            >
                Open target
            </Link>
            <Form
                v-if="props.canAnalyze"
                v-bind="DeepDiveController.store.form(business.id)"
                #default="{ processing }"
            >
                <Button type="submit" :disabled="processing">
                    <Sparkles /> Deep dive
                </Button>
            </Form>
            <Form
                v-else-if="props.canPropose && !business.target_id"
                v-bind="BusinessController.investigate.form(business.id)"
                #default="{ processing }"
            >
                <Button
                    type="submit"
                    variant="secondary"
                    :disabled="processing"
                >
                    <Search /> Propose as a target
                </Button>
            </Form>
            <Link
                :href="showBusiness(business.id)"
                class="text-sm font-medium text-primary hover:underline"
            >
                Profile and connections
            </Link>
        </div>
    </section>
</template>
