<script setup lang="ts">
import { Navigation, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { Spinner } from '@/components/ui/spinner';
import { radii } from '@/composables/useNearMe';
import type { NearMeOrigin, NearMeStatus } from '@/composables/useNearMe';
import { cn } from '@/lib/utils';
const props = defineProps<{
    origin: NearMeOrigin | null;
    status: NearMeStatus;
}>();
const radius = defineModel<number>('radius', { required: true });
const emit = defineEmits<{
    locate: [];
    zip: [zip: string];
    clear: [];
}>();
const zip = ref(props.origin?.zip ?? '');

// Follow the area once it changes, so the field never shows a ZIP code that isn't in use.
watch(
    () => props.origin,
    (origin) => (zip.value = origin?.zip ?? ''),
);
/** The ZIP code last sent, for messages about it once the field has changed. */
const asked = ref('');
const busy = computed(
    () => props.status === 'locating' || props.status === 'searching',
);
const zipReady = computed(() => /^\d{5}$/.test(zip.value.trim()));
function lookUp() {
    if (!zipReady.value || busy.value) {
        return;
    }
    asked.value = zip.value.trim();
    emit('zip', asked.value);
}
const message = computed(() => {
    switch (props.status) {
        case 'idle':
            return 'See what is near you: use your location or enter a ZIP code.';
        case 'locating':
            return 'Finding your location…';
        case 'searching':
            return `Looking up ZIP code ${asked.value}…`;
        case 'located':
            return props.origin?.zip
                ? `Near ZIP code ${props.origin.zip}`
                : 'Near your location';
        case 'denied':
            return 'Location access is blocked for this site. Allow it in your browser settings, or enter a ZIP code.';
        case 'unavailable':
            return "Your location isn't available right now. Enter a ZIP code instead.";
        case 'timeout':
            return 'Finding your location took too long. Try again, or enter a ZIP code.';
        case 'unsupported':
            return "This browser can't share your location here. Enter a ZIP code instead.";
        case 'unknown-zip':
            return `Couldn't find ZIP code ${asked.value}. Try a nearby one.`;
        case 'throttled':
            return 'Too many ZIP code lookups. Wait a minute and try again.';
        default:
            return "Couldn't look up that ZIP code right now. Try again.";
    }
});
const failed = computed(
    () => !['idle', 'locating', 'searching', 'located'].includes(props.status),
);
</script>

<template>
    <section
        aria-label="Your area"
        class="flex flex-wrap items-center gap-x-3 gap-y-2"
    >
        <Button type="button" :disabled="busy" @click="emit('locate')">
            <Spinner v-if="props.status === 'locating'" />
            <Navigation v-else />
            Near me
        </Button>

        <form class="flex items-center gap-1.5" @submit.prevent="lookUp">
            <label for="map-zip" class="sr-only">ZIP code</label>
            <Input
                id="map-zip"
                v-model="zip"
                class="w-28"
                inputmode="numeric"
                autocomplete="postal-code"
                maxlength="5"
                placeholder="ZIP code"
                aria-describedby="map-near-status"
                :aria-invalid="props.status === 'unknown-zip' || undefined"
                :disabled="busy"
            />
            <Button
                type="submit"
                variant="secondary"
                :disabled="busy || !zipReady"
            >
                <Spinner v-if="props.status === 'searching'" />
                Go
            </Button>
        </form>

        <div class="flex items-center gap-1.5">
            <label for="map-radius" class="text-sm text-muted-foreground">
                Within
            </label>
            <NativeSelect id="map-radius" v-model="radius" class="w-24">
                <option v-for="miles in radii" :key="miles" :value="miles">
                    {{ miles }} mi
                </option>
            </NativeSelect>
        </div>

        <p
            id="map-near-status"
            role="status"
            :class="
                cn(
                    'min-w-0 basis-full text-sm sm:basis-auto',
                    failed ? 'text-destructive' : 'text-muted-foreground',
                    props.status === 'located' && 'font-medium text-foreground',
                )
            "
        >
            {{ message }}
        </p>

        <Button
            v-if="props.origin"
            type="button"
            variant="ghost"
            :disabled="busy"
            @click="emit('clear')"
        >
            <X />
            Clear
        </Button>
    </section>
</template>
