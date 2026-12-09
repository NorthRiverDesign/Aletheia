import type { ScreeningRuleDetail } from '@/types';

/** Whole dollars from cents, e.g. 9000000 → "$90,000". Net award totals can be negative after de-obligations. */
export function dollars(cents: number) {
    const amount = `$${Math.abs(Math.trunc(cents / 100)).toLocaleString('en-US')}`;

    return cents < 0 ? `−${amount}` : amount;
}

/** The recipient's profile on USAspending.gov. */
export function usaspendingUrl(recipientId: string) {
    return `https://www.usaspending.gov/recipient/${encodeURIComponent(recipientId)}/latest`;
}

export function ruleDetail(rules: ScreeningRuleDetail[], value: string) {
    return rules.find((rule) => rule.value === value);
}

/** Violet for one flag, deeper for more, and teal for a tracked business without flags, matching the map pins. */
export function flagColor(flags: number) {
    if (flags === 0) {
        return '#0d9488';
    }

    return flags > 1 ? '#6d28d9' : '#8b5cf6';
}
