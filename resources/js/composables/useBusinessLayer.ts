import { useHttp } from '@inertiajs/vue3';
import { useDebounceFn, useIntervalFn } from '@vueuse/core';
import { computed, onBeforeUnmount, ref, shallowRef, watch } from 'vue';
import type { Ref } from 'vue';
import BusinessMapController from '@/actions/App/Http/Controllers/BusinessMapController';
import ScreeningRunController from '@/actions/App/Http/Controllers/ScreeningRunController';
import { businessIcon, flagColor } from '@/lib/businesses';
import { iconMarkup, L } from '@/lib/leaflet';
import type {
    BusinessView,
    MapBusiness,
    ScreenedAreaSummary,
    ScreeningRun,
} from '@/types';

export type BusinessLayerStatus =
    | 'idle'
    | 'loading'
    | 'loaded'
    | 'throttled'
    | 'error';

/** Above connection lines, below target pins. */
const PANE = 'mapBusinesses';

/**
 * Businesses in the map view, drawn as their own layer and refetched as the view moves: ones that
 * matched a screening rule, and ones members added or research found.
 */
export function useBusinessLayer(options: {
    map: () => L.Map | null;
    enabled: Ref<boolean>;
    /** Only pins matching this rule are drawn, when set. */
    rule: Ref<string | null>;
    selectedId: Ref<number | null>;
    onSelect: (id: number) => void;
}) {
    const businesses = shallowRef<MapBusiness[]>([]);
    const areas = shallowRef<ScreenedAreaSummary[]>([]);
    const runs = shallowRef<ScreeningRun[]>([]);
    const covered = ref(false);
    const truncated = ref(false);
    const status = ref<BusinessLayerStatus>('idle');
    /** Whether any view has loaded, so later loads keep the last answer on screen instead of a skeleton. */
    const loaded = ref(false);
    const http = useHttp();

    let attached: L.Map | null = null;
    let layer: L.LayerGroup | null = null;
    // Only the newest request may draw, so a slow answer for an old view can't replace a newer one.
    let attempt = 0;

    function view() {
        const bounds = attached!.getBounds();
        const west = Math.max(-180, bounds.getWest());
        const east = Math.min(180, bounds.getEast());

        // Zoomed out past the date line, the view wraps: ask for every longitude.
        return {
            south: Math.max(-90, bounds.getSouth()).toFixed(6),
            north: Math.min(90, bounds.getNorth()).toFixed(6),
            west: (west > east ? -180 : west).toFixed(6),
            east: (west > east ? 180 : east).toFixed(6),
        };
    }

    async function load() {
        if (!attached || !options.enabled.value) {
            return;
        }

        const run = ++attempt;
        status.value = 'loading';

        try {
            const answer = (await http.submit(
                BusinessMapController({ query: view() }),
            )) as BusinessView;

            if (run !== attempt) {
                return;
            }

            businesses.value = answer.businesses;
            areas.value = answer.areas;
            runs.value = answer.runs;
            covered.value = answer.covered;
            truncated.value = answer.truncated;
            status.value = 'loaded';
            loaded.value = true;
            draw();
        } catch (error) {
            if (run !== attempt) {
                return;
            }

            const code = (error as { response?: { status?: number } }).response
                ?.status;
            status.value = code === 429 ? 'throttled' : 'error';
        }
    }

    const loadSoon = useDebounceFn(load, 350);

    // Business names come from public records, so tooltips are text nodes, never HTML.
    function tooltip(members: MapBusiness[]) {
        const content = document.createElement('div');
        const title = document.createElement('div');
        title.className = 'font-medium';
        title.textContent =
            members.length > 1
                ? `${members.length} businesses here`
                : members[0].name;
        content.append(title);

        if (members.length > 1) {
            const names = document.createElement('div');
            names.textContent = members
                .slice(0, 3)
                .map((member) => member.name)
                .join(', ');
            content.append(names);
        }

        return content;
    }

    function pinIcon(lead: MapBusiness, count: number, selected: boolean) {
        const pin = document.createElement('div');
        pin.className = selected
            ? 'business-pin business-pin-selected'
            : 'business-pin';
        pin.style.setProperty('--pin', flagColor(lead.flags.length));
        pin.innerHTML = iconMarkup(
            businessIcon(
                lead.flags.map((flag) => flag.rule),
                lead.origin.value,
            ),
        );

        if (count > 1) {
            const badge = document.createElement('span');
            badge.className = 'business-pin-count';
            badge.textContent = String(count);
            pin.append(badge);
        }

        return L.divIcon({
            html: pin,
            className: 'business-pin-icon',
            iconSize: [26, 26],
            iconAnchor: [13, 13],
        });
    }

    function draw() {
        if (!attached || !layer) {
            return;
        }

        layer.clearLayers();

        if (!options.enabled.value) {
            return;
        }

        // Businesses at the same point become one pin.
        const points = new Map<string, MapBusiness[]>();

        for (const business of businesses.value) {
            if (
                business.latitude === null ||
                business.longitude === null ||
                (options.rule.value !== null &&
                    !business.flags.some(
                        (flag) => flag.rule === options.rule.value,
                    ))
            ) {
                continue;
            }

            const key = `${business.latitude.toFixed(5)},${business.longitude.toFixed(5)}`;
            points.set(key, [...(points.get(key) ?? []), business]);
        }

        for (const members of points.values()) {
            const selected = members.some(
                (member) => member.id === options.selectedId.value,
            );
            // The pin speaks for its most-flagged business.
            const lead = members.reduce((most, member) =>
                member.flags.length > most.flags.length ? member : most,
            );

            L.marker([members[0].latitude!, members[0].longitude!], {
                pane: PANE,
                icon: pinIcon(lead, members.length, selected),
                keyboard: false,
                // Keep the click off the map, which would clear the selection or place a target.
                bubblingMouseEvents: false,
            })
                .bindTooltip(tooltip(members), {
                    direction: 'top',
                    offset: [0, -14],
                })
                .on('click', () => options.onSelect(members[0].id))
                .addTo(layer);
        }
    }

    function attach(map: L.Map) {
        attached = map;

        if (!map.getPane(PANE)) {
            map.createPane(PANE).style.zIndex = '430';
        }

        layer = L.layerGroup().addTo(map);
        map.on('moveend', loadSoon);
        map.on('zoomend', scale);
        scale();
        void load();
    }

    // Pins shrink as the map zooms out, so a whole county stays readable; icons show in full close up.
    function scale() {
        const zoom = attached?.getZoom() ?? 0;
        const pane = attached?.getPane(PANE);

        pane?.classList.toggle('business-pins-far', zoom < 11);
        pane?.classList.toggle('business-pins-mid', zoom >= 11 && zoom < 13);
    }

    function detach() {
        attached?.off('moveend', loadSoon);
        attached?.off('zoomend', scale);
        layer?.remove();
        attached = null;
        layer = null;
    }

    // The map is created after this composable, so wait for it.
    watch(
        () => options.map(),
        (map) => {
            if (map && !attached) {
                attach(map);
            }
        },
        { immediate: true, flush: 'post' },
    );

    watch(options.enabled, (enabled) => {
        if (enabled) {
            void load();
        } else {
            attempt++;
            businesses.value = [];
            loaded.value = false;
            status.value = 'idle';
            draw();
        }
    });

    watch([options.selectedId, options.rule], draw);

    // While a county is being screened, check on the run alone, and fetch the view once when a
    // run ends so its pins appear.
    const active = (list: ScreeningRun[]) =>
        list.filter(
            (run) => run.status === 'queued' || run.status === 'running',
        ).length;
    const screening = computed(() => active(runs.value) > 0);
    const runsHttp = useHttp();

    async function checkRuns() {
        const before = active(runs.value);
        const answer = (await runsHttp.submit(
            ScreeningRunController.index(),
        )) as { runs: ScreeningRun[] };

        runs.value = answer.runs;

        if (active(answer.runs) < before) {
            void load();
        }
    }

    const poll = useIntervalFn(() => void checkRuns().catch(() => {}), 5000, {
        immediate: false,
    });

    watch(screening, (running) => (running ? poll.resume() : poll.pause()));

    onBeforeUnmount(detach);

    return {
        businesses,
        areas,
        runs,
        covered,
        truncated,
        status,
        loaded,
        reload: load,
    };
}
