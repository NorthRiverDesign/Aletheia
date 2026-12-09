<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import RiskScore from '@/components/RiskScore.vue';
import { show as showFinding } from '@/routes/findings';
import { show as showTarget } from '@/routes/targets';
import type { BusinessLeads, Option } from '@/types';

/** For reviewers: the business's investigation and the leads tied to it. */
defineProps<{
    leads: BusinessLeads;
    target: { id: number; name: string; status: Option } | null;
}>();
</script>

<template>
    <div class="space-y-8">
        <p v-if="target" class="text-sm">
            Investigated as the target
            <Link
                :href="showTarget(target.id)"
                class="font-medium text-primary hover:underline"
                >{{ target.name }}</Link
            >
            <span class="text-muted-foreground">
                ({{ target.status.label.toLowerCase() }})</span
            >.
        </p>

        <section v-if="leads.target.length" class="space-y-3">
            <h3 class="font-medium">Open leads on its target</h3>
            <ul class="divide-y rounded-xl ring-1 ring-border">
                <li
                    v-for="lead in leads.target"
                    :key="lead.id"
                    class="flex items-center gap-3 px-4 py-3"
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
        </section>

        <section v-if="leads.mentions.length" class="space-y-3">
            <h3 class="font-medium">Leads elsewhere that name it</h3>
            <ul class="divide-y rounded-xl ring-1 ring-border">
                <li
                    v-for="lead in leads.mentions"
                    :key="lead.id"
                    class="flex items-center gap-3 px-4 py-3"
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
                            >At {{ lead.target }}</span
                        >
                    </div>
                    <RiskScore :score="lead.risk_score" />
                </li>
            </ul>
        </section>
    </div>
</template>
