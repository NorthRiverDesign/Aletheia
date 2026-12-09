<?php

declare(strict_types=1);

namespace App\Services\Businesses;

use App\Enums\FindingStatus;
use App\Enums\LinkKind;
use App\Models\Business;
use App\Models\BusinessLink;
use App\Models\Finding;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Who and what a business is linked to. Built from the stored flags, the other businesses, the
 * people, organizations and addresses research and members recorded, and the leads already found,
 * plus a live public-record lookup. Connections are worked out when asked for; none are stored.
 */
class BusinessConnections
{
    /** Recent open leads searched for the business's name. */
    private const LEADS_SCANNED = 500;

    private const LEADS_SHOWN = 10;

    private UsaSpendingSource $awards;

    public function __construct(UsaSpendingSource $awards)
    {
        $this->awards = $awards;
    }

    /**
     * Other flagged businesses at the same address, and the same name at other addresses.
     *
     * @return array{same_address: array<int, array{id: int, name: string, rules: list<string>, origin: string}>, same_name: array<int, array{id: int, name: string, address: string, city: string|null, rules: list<string>, origin: string}>}
     */
    public function flagged(Business $business): array
    {
        $related = Business::query()
            ->whereKeyNot($business->id)
            ->where(fn ($query) => $query->where('address_key', $business->address_key)->orWhere('name_key', $business->name_key))
            ->orderBy('name')
            ->get(['id', 'name', 'name_key', 'address', 'address_key', 'city', 'rules', 'origin']);

        return [
            'same_address' => $related->where('address_key', $business->address_key)
                ->map(fn (Business $other): array => ['id' => $other->id, 'name' => $other->name, ...self::mark($other)])->values()->all(),
            'same_name' => $related->where('address_key', '!=', $business->address_key)
                ->map(fn (Business $other): array => ['id' => $other->id, 'name' => $other->name, 'address' => $other->address, 'city' => $other->city, ...self::mark($other)])->values()->all(),
        ];
    }

    /**
     * What a business's icon is drawn from.
     *
     * @return array{rules: list<string>, origin: string}
     */
    private static function mark(Business $business): array
    {
        return ['rules' => $business->rules ?? [], 'origin' => $business->origin->value];
    }

    /**
     * Businesses tied to this one through a recorded person, organization or address, whichever
     * side recorded it, with the reasons for each. Unverified research only counts for reviewers.
     *
     * Each tie notes the link here it runs through, if any, so it can be drawn from that link.
     *
     * @return list<array{id: int, name: string, city: string|null, flag_count: int, rules: list<string>, origin: string, reasons: list<string>, via: list<int>}>
     */
    public function linked(Business $business, User $viewer): array
    {
        $own = $business->links()->visibleTo($viewer)->get();
        $keys = fn (LinkKind $kind): array => $own->where('kind', $kind)->pluck('match_key')->all();

        // Their links naming the same person, organization or address, or naming this business or its address.
        $theirs = BusinessLink::query()
            ->visibleTo($viewer)
            ->where('business_id', '!=', $business->id)
            ->where(function ($query) use ($own, $business) {
                foreach ($own->groupBy(fn (BusinessLink $link): string => $link->kind->value) as $kind => $links) {
                    $query->orWhere(fn ($query) => $query->where('kind', $kind)->whereIn('match_key', $links->pluck('match_key')));
                }

                $query->orWhere(fn ($query) => $query->where('kind', LinkKind::Organization)->where('match_key', $business->name_key))
                    ->orWhere(fn ($query) => $query->where('kind', LinkKind::Address)->where('match_key', $business->address_key));
            })
            ->with('business:id,name,city,flag_count,rules,origin')
            ->get();

        // Businesses that are the organizations or sit at the addresses this one's links name.
        $named = Business::query()
            ->whereKeyNot($business->id)
            ->where(fn ($query) => $query->whereIn('name_key', $keys(LinkKind::Organization))->orWhereIn('address_key', $keys(LinkKind::Address)))
            ->get(['id', 'name', 'name_key', 'address_key', 'city', 'flag_count', 'rules', 'origin']);

        $found = [];
        $add = function (Business $other, string $reason, ?BusinessLink $via) use (&$found): void {
            $found[$other->id] ??= ['id' => $other->id, 'name' => $other->name, 'city' => $other->city, 'flag_count' => $other->flag_count, ...self::mark($other), 'reasons' => [], 'via' => []];
            $found[$other->id]['reasons'][] = $reason;

            if ($via !== null && ! in_array($via->id, $found[$other->id]['via'], true)) {
                $found[$other->id]['via'][] = $via->id;
            }
        };
        $role = fn (?string $role): string => $role !== null ? " ({$role})" : '';

        foreach ($theirs as $link) {
            $mine = $own->first(fn (BusinessLink $candidate): bool => $candidate->kind === $link->kind && $candidate->match_key === $link->match_key);

            $add($link->business, match (true) {
                $mine !== null && $link->kind === LinkKind::Person => "Both list {$link->name}: here{$role($mine->role)}, there{$role($link->role)}",
                $mine !== null && $link->kind === LinkKind::Organization => "Both tied to {$link->name}",
                $mine !== null => "Both list the address {$link->name}",
                $link->kind === LinkKind::Organization => 'Lists this business'.$role($link->role),
                default => "Lists this business's address".$role($link->role),
            }, $mine);
        }

        foreach ($named as $other) {
            foreach ($own as $link) {
                if ($link->kind === LinkKind::Organization && $link->match_key === $other->name_key) {
                    $add($other, 'Named here'.$role($link->role), $link);
                } elseif ($link->kind === LinkKind::Address && $link->match_key === $other->address_key) {
                    $add($other, "Located at this business's {$link->name}".$role($link->role), $link);
                }
            }
        }

        usort($found, fn (array $a, array $b): int => count($b['reasons']) <=> count($a['reasons']) ?: strcmp($a['name'], $b['name']));

        return $found;
    }

    /**
     * For reviewers: open leads on the business's own target, and leads at other targets that name
     * the business.
     *
     * @return array{target: array<int, array{id: int, title: string, risk_score: int}>, mentions: array<int, array{id: int, title: string, risk_score: int, target: string|null}>}
     */
    public function leads(Business $business): array
    {
        $open = fn () => Finding::query()->where('status', '!=', FindingStatus::Dismissed);

        $own = $business->target_id === null ? collect() : $open()
            ->where('target_id', $business->target_id)
            ->orderByDesc('risk_score')
            ->limit(self::LEADS_SHOWN)
            ->get(['id', 'title', 'risk_score']);

        $mentions = $open()
            ->when($business->target_id, fn ($query, int $targetId) => $query->where('target_id', '!=', $targetId))
            ->with('target:id,name')
            ->latest('id')
            ->limit(self::LEADS_SCANNED)
            ->get(['id', 'title', 'risk_score', 'target_id', 'entities'])
            ->filter(fn (Finding $finding): bool => in_array(
                $business->name_key,
                array_map(fn ($entity): string => RecordKeys::name((string) $entity), $finding->entities ?? []),
                true,
            ))
            ->sortByDesc('risk_score')
            ->take(self::LEADS_SHOWN);

        return [
            'target' => $own->map(fn (Finding $finding): array => ['id' => $finding->id, 'title' => $finding->title, 'risk_score' => $finding->risk_score])->values()->all(),
            'mentions' => $mentions->map(fn (Finding $finding): array => [
                'id' => $finding->id,
                'title' => $finding->title,
                'risk_score' => $finding->risk_score,
                'target' => $finding->target?->name,
            ])->values()->all(),
        ];
    }

    /**
     * Federal contracts and grants to the business's name in its state, looked up live and kept for
     * a day. A failed lookup throws and is not kept.
     *
     * @return list<array{recipient_id: string, name: string, kind: 'contracts'|'grants', amount_cents: int}>
     */
    public function federalAwards(Business $business): array
    {
        return Cache::remember("business-awards:{$business->id}", now()->addDay(), fn (): array => $this->awards->named(
            $business->name,
            $business->state->value,
            CarbonImmutable::now(),
            config()->integer('businesses.usaspending.years'),
            config()->string('businesses.usaspending.url'),
        ));
    }
}
