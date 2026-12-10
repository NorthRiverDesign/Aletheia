<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { MapPin } from '@lucide/vue';
import { placeSummary, plural } from '@/lib/mapPlaces';
import { index as targetsIndex, edit, show } from '@/routes/targets';
import type { MapPlace } from '@/types';

/** Targets with searches or leads but no map point, and how many quiet ones lack one too. */
const props = defineProps<{
    places: MapPlace[];
    /** Active targets without a location and without activity. */
    count: number;
    placingId: number | null;
}>();

const emit = defineEmits<{ place: [place: MapPlace] }>();
</script>

<template>
    <details
        v-if="props.places.length || props.count"
        class="shrink-0 rounded-xl border text-sm"
    >
        <summary
            class="cursor-pointer px-3 py-2 font-medium text-muted-foreground hover:text-foreground"
        >
            Not on the map
            <span class="tabular-nums"
                >({{ props.places.length + props.count }})</span
            >
        </summary>
        <ul
            v-if="props.places.length"
            class="max-h-48 divide-y overflow-y-auto border-t"
        >
            <li
                v-for="place in props.places"
                :key="place.id"
                class="flex items-center gap-3 p-3"
            >
                <div class="min-w-0 flex-1">
                    <Link
                        :href="show(place.id)"
                        class="block truncate font-medium hover:underline"
                    >
                        {{ place.name }}
                    </Link>
                    <div class="truncate text-xs text-muted-foreground">
                        {{ placeSummary(place) }}
                    </div>
                </div>
                <button
                    type="button"
                    :aria-pressed="props.placingId === place.id"
                    class="flex items-center gap-1 font-medium text-primary hover:underline"
                    @click="emit('place', place)"
                >
                    <MapPin class="size-3.5" /> Place
                </button>
                <Link
                    :href="edit(place.id)"
                    class="text-muted-foreground hover:text-foreground hover:underline"
                >
                    Edit
                </Link>
            </li>
        </ul>
        <p v-if="props.count" class="border-t p-3 text-muted-foreground">
            {{ plural(props.count, 'active target') }}
            {{ props.count === 1 ? "doesn't" : "don't" }} have a location yet.
            <Link :href="targetsIndex()" class="text-primary hover:underline">
                Browse targets
            </Link>
        </p>
    </details>
</template>
