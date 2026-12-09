import { useHttp } from '@inertiajs/vue3';
import {
    StorageSerializers,
    useLocalStorage,
    usePermission,
} from '@vueuse/core';
import { ref, watch } from 'vue';
import ZipCodeController from '@/actions/App/Http/Controllers/ZipCodeController';
import { L } from '@/lib/leaflet';

export const radii = [5, 10, 25, 50] as const;

const METERS_PER_MILE = 1609.344;

/**
 * Where "near me" is measured from. It is kept in this browser only: the server stores nothing about
 * it, and a ZIP code is only passed on to the Census Bureau to find where it is.
 */
export type NearMeOrigin = {
    latitude: number;
    longitude: number;
    /** The ZIP code it was found from, or null for the device's own location. */
    zip: string | null;
};

export type NearMeStatus =
    | 'idle'
    | 'locating'
    | 'searching'
    | 'located'
    | 'denied'
    | 'unavailable'
    | 'timeout'
    | 'unsupported'
    | 'unknown-zip'
    | 'throttled'
    | 'error';

type Located = {
    id: number;
    latitude: number | null;
    longitude: number | null;
};

const isOrigin = (value: unknown): value is NearMeOrigin => {
    const origin = value as NearMeOrigin | null;

    return (
        Number.isFinite(origin?.latitude) &&
        Math.abs(origin!.latitude) <= 90 &&
        Number.isFinite(origin?.longitude) &&
        Math.abs(origin!.longitude) <= 180 &&
        (origin!.zip === null || /^\d{5}$/.test(origin!.zip))
    );
};

export function formatMiles(miles: number) {
    if (miles < 0.1) {
        return 'under 0.1 mi';
    }

    return `${miles < 10 ? miles.toFixed(1) : Math.round(miles)} mi`;
}

const milesBetween = (a: NearMeOrigin, b: NearMeOrigin) =>
    L.latLng(a.latitude, a.longitude).distanceTo([b.latitude, b.longitude]) /
    METERS_PER_MILE;

/** A refreshed device fix closer than this to the saved one is jitter, not a move. */
const MOVED_MILES = 1;

const geolocationErrors: Record<number, NearMeStatus> = {
    1: 'denied',
    2: 'unavailable',
    3: 'timeout',
};

/** The member's own area on the map, from the browser's location or a ZIP code. */
export function useNearMe() {
    const origin = useLocalStorage<NearMeOrigin | null>(
        'aletheia.map.origin',
        null,
        { serializer: StorageSerializers.object },
    );
    const radius = useLocalStorage<number>('aletheia.map.radius', 10);

    // A hand-edited or outdated saved value would otherwise break the map on every visit.
    if (origin.value !== null && !isOrigin(origin.value)) {
        origin.value = null;
    }

    if (!(radii as readonly number[]).includes(radius.value)) {
        radius.value = 10;
    }

    const status = ref<NearMeStatus>(origin.value ? 'located' : 'idle');
    const http = useHttp();

    // Only the latest request may set the area, so a slow answer can't overwrite a newer choice.
    let attempt = 0;

    function settle(found: NearMeOrigin) {
        origin.value = found;
        status.value = 'located';
    }

    /** Use the device's location. A quiet refresh keeps the saved area if it fails. */
    function locate(quiet = false) {
        if (!window.isSecureContext || !('geolocation' in navigator)) {
            if (!quiet) {
                status.value = 'unsupported';
            }

            return;
        }

        const run = ++attempt;

        if (!quiet) {
            status.value = 'locating';
        }

        navigator.geolocation.getCurrentPosition(
            ({ coords }) => {
                const found = {
                    latitude: coords.latitude,
                    longitude: coords.longitude,
                    zip: null,
                };

                if (run !== attempt) {
                    return;
                }

                // A new spot reframes the map, so a quiet refresh only moves it for a real move.
                if (
                    quiet &&
                    origin.value &&
                    milesBetween(origin.value, found) < MOVED_MILES
                ) {
                    return;
                }

                settle(found);
            },
            (error) => {
                if (run === attempt && !quiet) {
                    status.value = geolocationErrors[error.code] ?? 'error';
                }
            },
            { timeout: 15000, maximumAge: 10 * 60 * 1000 },
        );
    }

    async function findZip(zip: string) {
        const run = ++attempt;

        status.value = 'searching';

        try {
            const center = (await http.submit(ZipCodeController(zip))) as {
                latitude: number;
                longitude: number;
            };

            if (run === attempt) {
                settle({ ...center, zip });
            }
        } catch (error) {
            if (run !== attempt) {
                return;
            }

            const code = (error as { response?: { status?: number } }).response
                ?.status;

            status.value =
                code === 404
                    ? 'unknown-zip'
                    : code === 429
                      ? 'throttled'
                      : 'error';
        }
    }

    function clear() {
        attempt++;
        origin.value = null;
        status.value = 'idle';
    }

    // A returning member whose area came from their device gets it refreshed, but only when the
    // browser already allows it: asking for permission waits for them to press the button.
    const permission = usePermission('geolocation');
    const stopWaiting = watch(permission, (state) => {
        if (!state) {
            return;
        }

        stopWaiting();

        if (state === 'granted' && origin.value?.zip === null) {
            locate(true);
        }
    });

    /** Miles from the origin to each place that has a location, or null with no origin. */
    function distances<T extends Located>(places: T[]) {
        if (!origin.value) {
            return null;
        }

        const center = L.latLng(origin.value.latitude, origin.value.longitude);
        const miles = new Map<number, number>();

        for (const place of places) {
            if (place.latitude !== null && place.longitude !== null) {
                miles.set(
                    place.id,
                    center.distanceTo([place.latitude, place.longitude]) /
                        METERS_PER_MILE,
                );
            }
        }

        return miles;
    }

    /** The places within the radius, nearest first, with their distances in miles. */
    function nearby<T extends Located>(places: T[]) {
        const all = distances(places);

        if (!all) {
            return null;
        }

        const miles = new Map(
            [...all].filter(([, distance]) => distance <= radius.value),
        );

        return {
            places: places
                .filter((place) => miles.has(place.id))
                .sort((a, b) => miles.get(a.id)! - miles.get(b.id)!),
            miles,
        };
    }

    return {
        origin,
        radius,
        status,
        locate: () => locate(),
        findZip,
        clear,
        nearby,
        distances,
        meters: () => radius.value * METERS_PER_MILE,
    };
}
