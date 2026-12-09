<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { businessIcon, flagColor } from '@/lib/businesses';
import { createMap, iconMarkup, L } from '@/lib/leaflet';
import type { BusinessOrigin } from '@/types';

/** Where the business is, on muted tiles so its pin stands out. Not interactive: the map page is. */
const props = defineProps<{
    latitude: number;
    longitude: number;
    rules: string[];
    origin: BusinessOrigin;
}>();

const container = ref<HTMLElement>();
let map: L.Map | null = null;

onMounted(() => {
    map = createMap(container.value!, {
        center: [props.latitude, props.longitude],
        zoom: 15,
        zoomControl: false,
        dragging: false,
        scrollWheelZoom: false,
        doubleClickZoom: false,
        boxZoom: false,
        keyboard: false,
        touchZoom: false,
        attributionControl: false,
    });

    const pin = document.createElement('div');
    pin.className = 'business-pin';
    pin.style.setProperty('--pin', flagColor(props.rules.length));
    pin.innerHTML = iconMarkup(businessIcon(props.rules, props.origin), 16);

    L.marker([props.latitude, props.longitude], {
        icon: L.divIcon({
            html: pin,
            className: 'business-pin-icon',
            iconSize: [32, 32],
            iconAnchor: [16, 16],
        }),
        interactive: false,
        keyboard: false,
    }).addTo(map);
});

onBeforeUnmount(() => {
    map?.remove();
    map = null;
});
</script>

<template>
    <div
        ref="container"
        class="mini-map isolate z-0 h-full w-full"
        aria-hidden="true"
    />
</template>
