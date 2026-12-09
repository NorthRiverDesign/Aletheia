<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { RefreshCw, ScanSearch } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { NativeSelect } from '@/components/ui/native-select';
import ScreeningRunStatus from '@/components/ScreeningRunStatus.vue';
import type { BusinessLayerStatus } from '@/composables/useBusinessLayer';
import { formatMiles } from '@/composables/useNearMe';
import { flagColor, ruleDetail } from '@/lib/businesses';
import { cn } from '@/lib/utils';
import { show as showBusiness } from '@/routes/businesses';
import type {
    MapBusiness,
    ScreenedAreaSummary,
    ScreeningRuleDetail,
    ScreeningRun,
} from '@/types';

const props = defineProps<{
    /** In view and matching the chosen pattern, in display order. */
    businesses: MapBusiness[];
    /** How many are in view before the pattern filter. */
    total: number;
    miles?: Map<number, number> | null;
    rules: ScreeningRuleDetail[];
    status: BusinessLayerStatus;
    /** Whether any view has loaded yet. */
    loaded: boolean;
    enabled: boolean;
    covered: boolean;
    truncated: boolean;
    areas: ScreenedAreaSummary[];
    selectedId: number | null;
    runs: ScreeningRun[];
    /** Admins screen the county at the map's center. */
    canScreen: boolean;
    /** While a screening request is on its way. */
    screening: boolean;
    now: Date;
}>();

const emit = defineEmits<{
    select: [id: number];
    retry: [];
    enable: [];
    screen: [];
}>();

const rule = defineModel<string | null>('rule', { required: true });

const firstLoad = computed(() => props.status === 'loading' && !props.loaded);

const date = (iso: string) =>
    new Date(iso).toLocaleDateString(undefined, {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });
</script>

<template>
    <div class="flex min-h-0 flex-1 flex-col gap-3">
        <p class="text-xs text-muted-foreground">
            Businesses whose public records match a fraud-vector pattern, and
            ones members added or research found. A flag is a reason to look
            closer, not a finding: most have an innocent explanation.
        </p>

        <ScreeningRunStatus
            v-for="run in runs"
            :key="run.id"
            :run="run"
            :now="now"
        />

        <Button
            v-if="canScreen && enabled"
            type="button"
            variant="secondary"
            size="sm"
            class="w-fit"
            :disabled="screening"
            @click="emit('screen')"
        >
            <ScanSearch /> Screen the county at the map's center
        </Button>

        <div
            v-if="!enabled"
            class="rounded-xl border border-dashed p-4 text-sm text-muted-foreground"
        >
            Business pins are turned off.
            <button
                type="button"
                class="font-medium text-primary hover:underline"
                @click="emit('enable')"
            >
                Show them
            </button>
        </div>

        <template v-else>
            <div class="flex items-center gap-2">
                <label
                    for="business-rule"
                    class="shrink-0 text-sm text-muted-foreground"
                >
                    Pattern
                </label>
                <NativeSelect id="business-rule" v-model="rule" class="min-w-0">
                    <option :value="null">Every pattern</option>
                    <option
                        v-for="option in rules"
                        :key="option.value"
                        :value="option.value"
                    >
                        {{ option.label }}
                    </option>
                </NativeSelect>
            </div>

            <div
                v-if="firstLoad"
                class="space-y-2"
                aria-busy="true"
                aria-label="Loading businesses"
            >
                <div
                    v-for="row in 3"
                    :key="row"
                    class="h-14 animate-pulse rounded-lg bg-muted"
                />
            </div>

            <div
                v-else-if="status === 'error' || status === 'throttled'"
                role="alert"
                class="flex items-center justify-between gap-3 rounded-xl border border-destructive/40 p-3 text-sm text-destructive"
            >
                {{
                    status === 'throttled'
                        ? 'Too many map requests. Wait a moment, then try again.'
                        : "Couldn't load businesses for this part of the map."
                }}
                <Button
                    type="button"
                    size="sm"
                    variant="secondary"
                    @click="emit('retry')"
                >
                    <RefreshCw /> Retry
                </Button>
            </div>

            <p
                v-else-if="!covered"
                class="rounded-xl border border-dashed p-4 text-sm text-muted-foreground"
            >
                No business data for this part of the map yet. Businesses are
                screened county by county{{
                    canScreen
                        ? ': screen this one with the button above.'
                        : '; a reviewer can screen this one.'
                }}
            </p>

            <template v-else>
                <details class="shrink-0 text-xs text-muted-foreground">
                    <summary class="cursor-pointer hover:text-foreground">
                        {{
                            areas.length === 1
                                ? `${areas[0].name} County, ${areas[0].state}, screened`
                                : `${areas.length} counties screened here`
                        }}
                    </summary>
                    <p
                        v-for="area in areas"
                        :key="`${area.state}-${area.name}`"
                        class="mt-1"
                    >
                        {{ area.name }} County, {{ area.state }}, screened
                        {{ date(area.screened_at) }}:
                        {{ area.businesses_checked.toLocaleString() }}
                        businesses checked,
                        {{ area.flagged.toLocaleString() }} flagged.
                    </p>
                </details>

                <p
                    v-if="!businesses.length"
                    class="rounded-xl border border-dashed p-4 text-sm text-muted-foreground"
                >
                    {{
                        total
                            ? 'No business in view matches this pattern.'
                            : 'No flagged businesses in view. Most businesses match nothing.'
                    }}
                </p>

                <ul
                    v-else
                    class="divide-y overflow-y-auto rounded-xl border lg:min-h-0"
                >
                    <li
                        v-for="business in businesses"
                        :key="business.id"
                        :class="
                            cn(
                                'flex items-center gap-3 p-3 transition-colors',
                                business.id === selectedId && 'bg-accent/60',
                            )
                        "
                    >
                        <span
                            class="size-2.5 shrink-0 rounded-full"
                            :style="{
                                backgroundColor: flagColor(
                                    business.flags.length,
                                ),
                            }"
                        />
                        <button
                            type="button"
                            class="min-w-0 flex-1 text-left"
                            :aria-pressed="business.id === selectedId"
                            @click="emit('select', business.id)"
                        >
                            <span class="flex items-center gap-2">
                                <span class="truncate font-medium">
                                    {{ business.name }}
                                </span>
                                <span
                                    v-if="business.votes_count"
                                    class="shrink-0 text-xs text-muted-foreground tabular-nums"
                                    :aria-label="`${business.votes_count} upvotes`"
                                    >▲ {{ business.votes_count }}</span
                                >
                            </span>
                            <span
                                class="block truncate text-xs text-muted-foreground"
                            >
                                <template v-if="miles?.has(business.id)"
                                    >{{ formatMiles(miles.get(business.id)!) }}
                                    ·
                                </template>
                                {{
                                    business.flags
                                        .map(
                                            (flag) =>
                                                ruleDetail(rules, flag.rule)
                                                    ?.label ?? flag.rule,
                                        )
                                        .join(' · ') || business.origin.label
                                }}
                            </span>
                        </button>
                        <Link
                            :href="showBusiness(business.id)"
                            class="text-sm font-medium text-primary hover:underline"
                        >
                            Profile
                        </Link>
                    </li>
                </ul>

                <p v-if="truncated" class="text-xs text-muted-foreground">
                    Showing the most-flagged businesses only. Zoom in to see the
                    rest.
                </p>
            </template>
        </template>
    </div>
</template>
