import { setLayoutProps } from '@inertiajs/vue3';
import { watch } from 'vue';
import type { BreadcrumbItem } from '@/types';

/**
 * Keep the layout's breadcrumb trail in step with the record a page shows. One page component
 * serves every record, so a static trail can't name it.
 */
export function useBreadcrumbs(trail: () => BreadcrumbItem[]) {
    watch(trail, (breadcrumbs) => setLayoutProps({ breadcrumbs }), {
        immediate: true,
    });
}
