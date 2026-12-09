<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\DeepDive;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin DeepDive
 */
class DeepDiveResource extends JsonResource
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
            'status' => ['value' => $this->status->value, 'label' => $this->status->label()],
            'summary' => $this->summary,
            'risk_score' => $this->risk_score,
            'concerns' => $this->concerns ?? [],
            'model' => $this->model,
            'error' => $this->error,
            'cost_usd' => isset($this->usage['cost_usd']) ? (float) $this->usage['cost_usd'] : null,
            'web_searches' => isset($this->usage['web_searches']) ? (int) $this->usage['web_searches'] : null,
            'requester' => $this->whenLoaded('requester', fn () => $this->requester?->name),
            'created_at' => $this->created_at?->toIso8601String(),
            'started_at' => $this->started_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'cooldown_until' => $this->cooldownUntil()?->toIso8601String(),
        ];
    }
}
