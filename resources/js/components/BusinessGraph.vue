<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Briefcase, Copy, MapPin, MapPinned, UserRound } from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
import { computed, ref } from 'vue';
import { businessIcon, flagColor } from '@/lib/businesses';
import { show as showBusiness } from '@/routes/businesses';
import type {
    BusinessLink,
    BusinessMarkData,
    BusinessMatches,
    LinkedBusiness,
} from '@/types';

/**
 * The connection board: the business at the center, the people, organizations and addresses tied
 * to it around it, and the other businesses those lead to on the outer ring. Unverified research
 * is dashed. Businesses open when picked.
 */
const props = withDefaults(
    defineProps<{
        center: BusinessMarkData & { name: string };
        links: BusinessLink[];
        linked: LinkedBusiness[];
        matches: BusinessMatches;
        /** A shorter board with fewer businesses per tie, for the overview. */
        compact?: boolean;
    }>(),
    { compact: false },
);

type Node = {
    key: string;
    x: number;
    y: number;
    r: number;
    label: string;
    title: string;
    icon: LucideIcon | null;
    color: string;
    businessId?: number;
    /** Hubs are the ties around the center; the rest hang off one. */
    hub?: string;
    more?: number;
};

type Edge = {
    key: string;
    d: string;
    hub: string;
    dashed: boolean;
    /** For a spoke from the business: the tie's height, drawn once the board's height is known. */
    to?: number;
};

const WIDTH = 720;
const PADDING = 36;
/** Where each layer sits; labels run to the right of the outer one. */
const COLUMNS = { center: 56, hub: 260, child: 450 };
const maxHubs = computed(() => (props.compact ? 5 : 12));

const kinds: Record<string, { icon: LucideIcon; color: string }> = {
    person: { icon: UserRound, color: '#0284c7' },
    organization: { icon: Briefcase, color: '#d97706' },
    address: { icon: MapPin, color: '#475569' },
};

const hovered = ref<string | null>(null);

const truncate = (text: string, length: number) =>
    text.length > length ? `${text.slice(0, length - 1)}…` : text;

const businessNode = (
    business: BusinessMarkData & { id: number; name: string },
    key: string,
    length = 34,
) => ({
    key,
    label: truncate(business.name, length),
    title: business.name,
    icon: businessIcon(business.rules, business.origin),
    color: flagColor(business.rules.length),
    businessId: business.id,
});

const board = computed(() => {
    const perHub = props.compact ? 3 : 5;

    // Each hub is a tie from the center, with the businesses it leads to.
    type Hub = Omit<Node, 'x' | 'y' | 'r'> & {
        dashed: boolean;
        children: ReturnType<typeof businessNode>[];
    };
    const hubs: Hub[] = [];
    const placed = new Set<number>();

    for (const link of props.links) {
        const kind = kinds[link.kind.value];

        hubs.push({
            key: `link-${link.id}`,
            label: truncate(link.name, 26),
            title: [link.name, link.role].filter(Boolean).join(', '),
            icon: kind.icon,
            color: kind.color,
            dashed: !link.verified,
            children: props.linked
                .filter((other) => other.via.includes(link.id))
                .map((other) => {
                    placed.add(other.id);

                    return businessNode(other, `link-${link.id}-${other.id}`);
                }),
        });
    }

    if (props.matches.same_address.length) {
        hubs.push({
            key: 'same-address',
            label: `Same address (${props.matches.same_address.length})`,
            title: 'Other businesses Aletheia holds at this address',
            icon: MapPinned,
            color: '#7c3aed',
            dashed: false,
            children: props.matches.same_address.map((other) =>
                businessNode(other, `same-address-${other.id}`),
            ),
        });
    }

    if (props.matches.same_name.length) {
        hubs.push({
            key: 'same-name',
            label: `Same name (${props.matches.same_name.length})`,
            title: 'The same name at other addresses',
            icon: Copy,
            color: '#7c3aed',
            dashed: false,
            children: props.matches.same_name.map((other) =>
                businessNode(other, `same-name-${other.id}`),
            ),
        });
    }

    // Ties that run straight here, such as another business naming this one, sit on the inner ring.
    for (const other of props.linked) {
        if (!placed.has(other.id)) {
            hubs.push({
                ...businessNode(other, `direct-${other.id}`, 26),
                dashed: false,
                children: [],
            });
        }
    }

    // Left to right: the business, its ties, then the businesses each tie leads to, one row each.
    const shown = hubs.slice(0, maxHubs.value);
    const nodes: Node[] = [];
    const edges: Edge[] = [];
    const rowHeight = props.compact ? 44 : 48;
    const curve = (x1: number, y1: number, x2: number, y2: number) => {
        const middle = (x1 + x2) / 2;

        return `M ${x1} ${y1} C ${middle} ${y1}, ${middle} ${y2}, ${x2} ${y2}`;
    };
    let row = 0;

    for (const hub of shown) {
        const children = hub.children.slice(0, perHub);
        const hidden = hub.children.length - children.length;
        const rows = Math.max(1, children.length + (hidden > 0 ? 1 : 0));
        const top = PADDING + row * rowHeight;
        const hubY = top + ((rows - 1) * rowHeight) / 2;

        nodes.push({ ...hub, x: COLUMNS.hub, y: hubY, r: 16, hub: hub.key });
        edges.push({
            key: `center-${hub.key}`,
            d: '',
            hub: hub.key,
            dashed: hub.dashed,
            to: hubY,
        });

        const slots: (ReturnType<typeof businessNode> | null)[] = [
            ...children,
            ...(hidden > 0 ? [null] : []),
        ];

        slots.forEach((child, slot) => {
            const y = top + slot * rowHeight;

            nodes.push(
                child
                    ? { ...child, x: COLUMNS.child, y, r: 12, hub: hub.key }
                    : {
                          key: `${hub.key}-more`,
                          x: COLUMNS.child,
                          y,
                          r: 12,
                          label: '',
                          title: `${hidden} more, listed below`,
                          icon: null,
                          color: '#94a3b8',
                          hub: hub.key,
                          more: hidden,
                      },
            );
            edges.push({
                key: `${hub.key}-${slot}`,
                d: curve(COLUMNS.hub + 16, hubY, COLUMNS.child - 12, y),
                hub: hub.key,
                dashed: hub.dashed,
            });
        });

        row += rows;
    }

    const height = Math.max(
        PADDING * 2 + (row - 1) * rowHeight,
        props.compact ? 160 : 200,
    );
    const cy = row ? PADDING + ((row - 1) * rowHeight) / 2 : height / 2;

    // Spokes from the business, now that its height is known.
    for (const edge of edges) {
        if (edge.to !== undefined) {
            edge.d = curve(COLUMNS.center + 24, cy, COLUMNS.hub - 16, edge.to);
        }
    }

    return {
        cx: COLUMNS.center,
        cy,
        height,
        nodes,
        edges,
        hidden: hubs.length - shown.length,
    };
});

const centerIcon = computed(() =>
    businessIcon(props.center.rules, props.center.origin),
);

const dim = (hub: string | undefined) =>
    hovered.value !== null && hub !== hovered.value;

function open(node: Node) {
    if (node.businessId !== undefined) {
        router.visit(showBusiness(node.businessId).url);
    }
}
</script>

<template>
    <figure class="space-y-3">
        <div
            class="overflow-hidden rounded-2xl bg-slate-50 ring-1 ring-slate-200 dark:bg-slate-900/60 dark:ring-slate-800"
        >
            <svg
                :viewBox="`0 0 ${WIDTH} ${board.height}`"
                class="block h-auto w-full text-slate-300 dark:text-slate-700"
                role="img"
                :aria-label="`Connections of ${center.name}`"
            >
                <defs>
                    <pattern
                        id="board-dots"
                        width="18"
                        height="18"
                        patternUnits="userSpaceOnUse"
                    >
                        <circle cx="1" cy="1" r="1" fill="currentColor" />
                    </pattern>
                </defs>
                <rect width="100%" height="100%" fill="url(#board-dots)" />

                <g fill="none" stroke-width="1.5" stroke-linecap="round">
                    <path
                        v-for="edge in board.edges"
                        :key="edge.key"
                        :d="edge.d"
                        class="stroke-slate-400 transition-opacity duration-200 dark:stroke-slate-500"
                        :stroke-dasharray="edge.dashed ? '5 5' : undefined"
                        :opacity="dim(edge.hub) ? 0.2 : 0.9"
                    />
                </g>

                <g
                    v-for="node in board.nodes"
                    :key="node.key"
                    class="transition-opacity duration-200 outline-none [&:focus-visible>circle]:stroke-primary"
                    :class="node.businessId !== undefined && 'cursor-pointer'"
                    :opacity="dim(node.hub) ? 0.3 : 1"
                    :role="node.businessId !== undefined ? 'link' : undefined"
                    :tabindex="node.businessId !== undefined ? 0 : undefined"
                    :aria-label="node.title"
                    @mouseenter="hovered = node.hub ?? null"
                    @mouseleave="hovered = null"
                    @click="open(node)"
                    @keydown.enter="open(node)"
                >
                    <title>{{ node.title }}</title>
                    <circle
                        :cx="node.x"
                        :cy="node.y"
                        :r="node.r"
                        :fill="node.color"
                        stroke="#fff"
                        stroke-width="2.5"
                    />
                    <component
                        :is="node.icon"
                        v-if="node.icon"
                        :x="node.x - node.r * 0.5"
                        :y="node.y - node.r * 0.5"
                        :size="node.r"
                        color="#fff"
                        :stroke-width="2.25"
                    />
                    <text
                        v-else
                        :x="node.x"
                        :y="node.y + 4"
                        text-anchor="middle"
                        class="fill-white text-[11px] font-semibold"
                    >
                        +{{ node.more }}
                    </text>
                    <text
                        v-if="node.label"
                        v-bind="
                            node.x === COLUMNS.child
                                ? {
                                      x: node.x + node.r + 8,
                                      y: node.y + 4,
                                      'text-anchor': 'start',
                                  }
                                : {
                                      x: node.x,
                                      y: node.y - node.r - 8,
                                      'text-anchor': 'middle',
                                  }
                        "
                        class="fill-slate-700 text-[12px] font-medium dark:fill-slate-300"
                    >
                        {{ node.label }}
                    </text>
                </g>

                <g>
                    <circle
                        :cx="board.cx"
                        :cy="board.cy"
                        r="30"
                        :fill="flagColor(center.rules.length)"
                        opacity="0.18"
                    />
                    <circle
                        :cx="board.cx"
                        :cy="board.cy"
                        r="24"
                        :fill="flagColor(center.rules.length)"
                        stroke="#fff"
                        stroke-width="3"
                    />
                    <component
                        :is="centerIcon"
                        :x="board.cx - 12"
                        :y="board.cy - 12"
                        :size="24"
                        color="#fff"
                        :stroke-width="2.25"
                    />
                </g>
            </svg>
        </div>

        <figcaption
            class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted-foreground"
        >
            <span class="flex items-center gap-1.5"
                ><UserRound class="size-3.5 text-sky-600" /> Person</span
            >
            <span class="flex items-center gap-1.5"
                ><Briefcase class="size-3.5 text-amber-600" />
                Organization</span
            >
            <span class="flex items-center gap-1.5"
                ><MapPin class="size-3.5 text-slate-600" /> Address</span
            >
            <span class="flex items-center gap-1.5">
                <span
                    class="w-6 border-t-2 border-dashed border-slate-400"
                    aria-hidden="true"
                />
                Unverified research
            </span>
            <span v-if="board.hidden > 0"
                >{{ board.hidden }} more ties are listed below</span
            >
        </figcaption>
    </figure>
</template>
