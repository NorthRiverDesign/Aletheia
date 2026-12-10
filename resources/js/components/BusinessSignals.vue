<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';
import { ruleDetail, ruleIcon } from '@/lib/businesses';
import type { BusinessFlag, ScreeningRuleDetail } from '@/types';

/** The patterns a business matched, each led by the fact that decided it. */
defineProps<{
    flags: BusinessFlag[];
    rules: ScreeningRuleDetail[];
}>();
</script>

<template>
    <ul class="divide-y divide-violet-100 dark:divide-violet-950">
        <li
            v-for="flag in flags"
            :key="flag.rule"
            class="flex gap-4 py-4 first:pt-0 last:pb-0"
        >
            <span
                class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-violet-100 text-violet-700 dark:bg-violet-950 dark:text-violet-300"
                aria-hidden="true"
            >
                <component :is="ruleIcon(flag.rule)" class="size-5" />
            </span>
            <div class="min-w-0 flex-1 space-y-1">
                <p class="font-medium">
                    {{ ruleDetail(rules, flag.rule)?.label ?? flag.rule }}
                </p>
                <p v-if="flag.facts[0]" class="text-sm">{{ flag.facts[0] }}</p>
                <ul
                    v-if="flag.facts.length > 1"
                    class="space-y-0.5 text-sm text-muted-foreground"
                >
                    <li v-for="fact in flag.facts.slice(1)" :key="fact">
                        {{ fact }}
                    </li>
                </ul>
                <details
                    v-if="ruleDetail(rules, flag.rule)"
                    class="group text-sm text-muted-foreground"
                >
                    <summary
                        class="flex w-fit cursor-pointer list-none items-center gap-1 text-xs font-medium hover:text-foreground"
                    >
                        About this pattern
                        <ChevronDown
                            class="size-3.5 transition-transform group-open:rotate-180"
                        />
                    </summary>
                    <p class="mt-2 max-w-prose">
                        {{ ruleDetail(rules, flag.rule)!.explanation }}
                    </p>
                    <p class="mt-1 text-xs">
                        Checked against the vector
                        <span class="font-medium text-foreground">{{
                            ruleDetail(rules, flag.rule)!.vector
                        }}</span>
                    </p>
                </details>
            </div>
        </li>
    </ul>
</template>
