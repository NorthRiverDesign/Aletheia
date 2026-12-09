<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Network } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import { flagColor } from '@/lib/businesses';
import { plural } from '@/lib/mapPlaces';
import { show as showBusiness } from '@/routes/businesses';
import type { LinkedBusiness } from '@/types';

/** Other businesses tied to this one through a recorded person, organization or address. */
defineProps<{
    linked: LinkedBusiness[];
}>();
</script>

<template>
    <section class="space-y-3">
        <Heading
            variant="small"
            title="Connected businesses"
            description="Tied through the people, organizations and addresses recorded here and on other businesses."
        />
        <ul v-if="linked.length" class="divide-y rounded-xl border">
            <li
                v-for="other in linked"
                :key="other.id"
                class="flex items-start gap-3 p-3"
            >
                <span
                    class="mt-1.5 size-2.5 shrink-0 rounded-full"
                    :style="{ backgroundColor: flagColor(other.flag_count) }"
                />
                <div class="min-w-0 flex-1 text-sm">
                    <p class="flex flex-wrap items-baseline gap-x-2">
                        <Link
                            :href="showBusiness(other.id)"
                            class="font-medium hover:underline"
                            >{{ other.name }}</Link
                        >
                        <span v-if="other.city" class="text-muted-foreground">{{
                            other.city
                        }}</span>
                        <span
                            v-if="other.flag_count"
                            class="text-xs text-violet-700 dark:text-violet-300"
                            >{{ plural(other.flag_count, 'flag') }}</span
                        >
                    </p>
                    <ul class="text-muted-foreground">
                        <li v-for="reason in other.reasons" :key="reason">
                            {{ reason }}
                        </li>
                    </ul>
                </div>
            </li>
        </ul>
        <p
            v-else
            class="flex items-center gap-2 rounded-xl border border-dashed p-4 text-sm text-muted-foreground"
        >
            <Network class="size-4 shrink-0" />
            None yet. Connections appear as people, organizations and addresses
            are recorded here and on other businesses.
        </p>
    </section>
</template>
