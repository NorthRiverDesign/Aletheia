<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import BusinessMark from '@/components/BusinessMark.vue';
import { show as showBusiness } from '@/routes/businesses';
import type { BusinessMatches, LinkedBusiness } from '@/types';

/**
 * Every other business tied to this one: through a recorded person, organization or address, or
 * by sharing its address or name. Most ties first.
 */
const props = defineProps<{
    linked: LinkedBusiness[];
    matches: BusinessMatches;
}>();

const rows = computed(() => {
    const rows = new Map<
        number,
        Pick<LinkedBusiness, 'id' | 'name' | 'city' | 'rules' | 'origin'> & {
            reasons: string[];
        }
    >();

    for (const other of props.linked) {
        rows.set(other.id, { ...other, reasons: [...other.reasons] });
    }

    for (const other of props.matches.same_address) {
        const row = rows.get(other.id) ?? { ...other, city: null, reasons: [] };
        row.reasons.push('Same address');
        rows.set(other.id, row);
    }

    for (const other of props.matches.same_name) {
        const row = rows.get(other.id) ?? { ...other, reasons: [] };
        row.reasons.push(`Same name, at ${other.address}`);
        rows.set(other.id, row);
    }

    return [...rows.values()].sort(
        (a, b) =>
            b.reasons.length - a.reasons.length || a.name.localeCompare(b.name),
    );
});
</script>

<template>
    <ul class="divide-y rounded-xl ring-1 ring-border">
        <li
            v-for="row in rows"
            :key="row.id"
            class="flex items-start gap-3 px-4 py-3"
        >
            <BusinessMark :rules="row.rules" :origin="row.origin" />
            <div class="min-w-0 flex-1 text-sm">
                <p class="flex flex-wrap items-baseline gap-x-2">
                    <Link
                        :href="showBusiness(row.id)"
                        class="font-medium hover:underline"
                        >{{ row.name }}</Link
                    >
                    <span v-if="row.city" class="text-muted-foreground">{{
                        row.city
                    }}</span>
                </p>
                <ul class="mt-1 flex flex-wrap gap-1.5">
                    <li
                        v-for="reason in row.reasons"
                        :key="reason"
                        class="rounded-md bg-muted px-2 py-0.5 text-xs text-muted-foreground"
                    >
                        {{ reason }}
                    </li>
                </ul>
            </div>
        </li>
    </ul>
</template>
