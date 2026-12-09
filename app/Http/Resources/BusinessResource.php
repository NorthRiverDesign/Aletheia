<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\ScreeningRule;
use App\Models\Business;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A business as the map, the list and its profile show it: where it is, how it came to Aletheia,
 * which patterns it matched and the numbers behind them, and what it received.
 *
 * @mixin Business
 */
class BusinessResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'origin' => ['value' => $this->origin->value, 'label' => $this->origin->label()],
            'address' => $this->address,
            'city' => $this->city,
            'state' => $this->state->value,
            'zip5' => $this->zip5,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'flags' => array_values(array_filter(array_map(function (array $flag): ?array {
                $rule = ScreeningRule::tryFrom((string) $flag['rule']);

                return $rule === null ? null : ['rule' => $rule->value, 'facts' => $rule->facts($flag)];
            }, $this->flags))),
            'ppp_cents' => $this->pppTotalCents(),
            'ppp_loans' => count($this->records['ppp'] ?? []),
            'federal_cents' => $this->federalTotalCents(),
            'votes_count' => $this->votes_count,
            'has_voted' => (bool) $this->resource->getAttribute('has_voted'),
            'target_id' => $this->target_id,
            'screened_at' => $this->screened_at?->toIso8601String(),
            'deep_dive' => $this->whenLoaded('latestDeepDive', fn (): ?array => $this->latestDeepDive === null ? null : [
                'status' => $this->latestDeepDive->status->value,
                'risk_score' => $this->latestDeepDive->risk_score,
            ]),
        ];
    }
}
