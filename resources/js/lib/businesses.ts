import type { ScreeningRuleDetail } from '@/types';

/** Whole dollars from cents, e.g. 9000000 → "$90,000". */
export function dollars(cents: number) {
    return `$${Math.trunc(cents / 100).toLocaleString('en-US')}`;
}

/** The recipient's profile on USAspending.gov. */
export function usaspendingUrl(recipientId: string) {
    return `https://www.usaspending.gov/recipient/${encodeURIComponent(recipientId)}/latest`;
}

export function ruleDetail(rules: ScreeningRuleDetail[], value: string) {
    return rules.find((rule) => rule.value === value);
}

/** Violet for one flag, deeper for more, matching the map pins. */
export function flagColor(flags: number) {
    return flags > 1 ? '#6d28d9' : '#8b5cf6';
}
