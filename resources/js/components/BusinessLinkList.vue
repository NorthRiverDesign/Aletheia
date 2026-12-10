<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    Building2,
    Check,
    ExternalLink,
    MapPin,
    Trash2,
    User,
} from '@lucide/vue';
import { computed } from 'vue';
import BusinessLinkController from '@/actions/App/Http/Controllers/BusinessLinkController';
import { show as showBusiness } from '@/routes/businesses';
import type { BusinessLink, LinkKind } from '@/types';

/**
 * People, organizations and addresses tied to a business. Reviewers verify or remove what
 * research found; organizations named can open, or become, businesses of their own.
 */
const props = defineProps<{
    links: BusinessLink[];
    /** Business ids of organizations Aletheia already holds, by link id. */
    held: Record<number, number>;
    canReview: boolean;
    canTrack: boolean;
}>();

const groups = computed(() =>
    (
        [
            { kind: 'person', title: 'People', icon: User },
            { kind: 'organization', title: 'Organizations', icon: Building2 },
            { kind: 'address', title: 'Other addresses', icon: MapPin },
        ] as const
    )
        .map((group) => ({
            ...group,
            links: props.links.filter(
                (link) => link.kind.value === (group.kind as LinkKind),
            ),
        }))
        .filter((group) => group.links.length),
);

const confirmRemoval = (link: BusinessLink) =>
    window.confirm(
        `Remove ${link.name}? It stops connecting this business to others.`,
    );

const action =
    'inline-flex items-center gap-1 text-xs font-medium hover:underline';
</script>

<template>
    <div class="space-y-5">
        <div v-for="group in groups" :key="group.kind" class="space-y-2">
            <h3
                class="flex items-center gap-1.5 text-xs font-medium text-muted-foreground"
            >
                <component :is="group.icon" class="size-3.5" />
                {{ group.title }}
            </h3>
            <ul class="divide-y rounded-xl border">
                <li
                    v-for="link in group.links"
                    :key="link.id"
                    class="flex flex-wrap items-start gap-x-4 gap-y-1 p-3"
                >
                    <div class="min-w-0 flex-1 basis-60 text-sm">
                        <p class="flex flex-wrap items-baseline gap-x-2">
                            <Link
                                v-if="held[link.id]"
                                :href="showBusiness(held[link.id])"
                                class="font-medium text-primary hover:underline"
                                >{{ link.name }}</Link
                            >
                            <span v-else class="font-medium">{{
                                link.name
                            }}</span>
                            <span
                                v-if="link.role"
                                class="text-muted-foreground"
                                >{{ link.role }}</span
                            >
                            <span
                                v-if="!link.verified"
                                class="rounded bg-amber-100 px-1.5 text-[11px] font-medium text-amber-900 dark:bg-amber-950 dark:text-amber-200"
                                :title="link.origin.label"
                                >{{
                                    link.origin.value === 'research'
                                        ? 'Unverified research'
                                        : 'Unverified'
                                }}</span
                            >
                        </p>
                        <p
                            v-if="
                                link.kind.value === 'organization' &&
                                link.street
                            "
                            class="text-xs text-muted-foreground"
                        >
                            {{
                                [
                                    link.street,
                                    link.city,
                                    [link.state, link.zip5]
                                        .filter(Boolean)
                                        .join(' '),
                                ]
                                    .filter(Boolean)
                                    .join(', ')
                            }}
                        </p>
                        <p v-if="link.detail" class="text-muted-foreground">
                            {{ link.detail }}
                        </p>
                    </div>
                    <div class="flex shrink-0 items-center gap-3">
                        <a
                            v-if="link.source_url"
                            :href="link.source_url"
                            target="_blank"
                            rel="noopener noreferrer"
                            :class="[action, 'text-primary']"
                        >
                            Source <ExternalLink class="size-3" />
                        </a>
                        <Link
                            v-if="
                                canTrack &&
                                link.kind.value === 'organization' &&
                                link.street &&
                                !held[link.id]
                            "
                            :href="BusinessLinkController.track(link.id)"
                            method="post"
                            as="button"
                            :class="[action, 'text-primary']"
                        >
                            <Building2 class="size-3" /> Track
                        </Link>
                        <Link
                            v-if="canReview && !link.verified"
                            :href="BusinessLinkController.verify(link.id)"
                            method="patch"
                            as="button"
                            preserve-scroll
                            :class="[
                                action,
                                'text-emerald-700 dark:text-emerald-400',
                            ]"
                        >
                            <Check class="size-3" /> Verify
                        </Link>
                        <Link
                            v-if="canReview"
                            :href="BusinessLinkController.destroy(link.id)"
                            method="delete"
                            as="button"
                            preserve-scroll
                            :on-before="() => confirmRemoval(link)"
                            :class="[
                                action,
                                'text-muted-foreground hover:text-destructive',
                            ]"
                            :aria-label="`Remove ${link.name}`"
                        >
                            <Trash2 class="size-3" />
                        </Link>
                    </div>
                </li>
            </ul>
        </div>
    </div>
</template>
