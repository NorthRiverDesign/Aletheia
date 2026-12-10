import {
    BadgeDollarSign,
    Bookmark,
    Building2,
    Landmark,
    Repeat2,
    Sparkles,
    Store,
} from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
import type { BusinessOrigin, ScreeningRuleDetail } from '@/types';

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

/** What each screening pattern looks like on the map and in lists. */
const ruleIcons: Record<string, LucideIcon> = {
    ppp_over_payroll_cap: BadgeDollarSign,
    ppp_repeat_draw: Repeat2,
    shared_contractor_address: Landmark,
    shared_borrower_address: Building2,
};

export function ruleIcon(rule: string): LucideIcon {
    return ruleIcons[rule] ?? Store;
}

/**
 * The icon for a business: its most telling pattern when flagged (in the order above), otherwise
 * how it came to Aletheia.
 */
export function businessIcon(
    rules: string[],
    origin: BusinessOrigin | null = null,
): LucideIcon {
    const rule = Object.keys(ruleIcons).find((key) => rules.includes(key));

    if (rule) {
        return ruleIcons[rule];
    }

    return origin === 'research'
        ? Sparkles
        : origin === 'member'
          ? Bookmark
          : Store;
}
