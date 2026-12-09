<?php

declare(strict_types=1);

namespace App\Services\Businesses;

use App\Enums\FindingStatus;
use App\Models\Business;
use App\Models\Finding;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Who and what a flagged business is linked to. Built from the stored flags, the other flagged
 * businesses and the leads already found, plus a live public-record lookup; none of it is stored.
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
     * @return array{same_address: array<int, array{id: int, name: string}>, same_name: array<int, array{id: int, name: string, address: string, city: string|null}>}
     */
    public function flagged(Business $business): array
    {
        $related = Business::query()
            ->whereKeyNot($business->id)
            ->where(fn ($query) => $query->where('address_key', $business->address_key)->orWhere('name_key', $business->name_key))
            ->orderBy('name')
            ->get(['id', 'name', 'name_key', 'address', 'address_key', 'city']);

        return [
            'same_address' => $related->where('address_key', $business->address_key)
                ->map(fn (Business $other): array => ['id' => $other->id, 'name' => $other->name])->values()->all(),
            'same_name' => $related->where('address_key', '!=', $business->address_key)
                ->map(fn (Business $other): array => ['id' => $other->id, 'name' => $other->name, 'address' => $other->address, 'city' => $other->city])->values()->all(),
        ];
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
