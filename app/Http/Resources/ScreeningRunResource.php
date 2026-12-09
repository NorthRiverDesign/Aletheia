<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\ScreeningRun;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ScreeningRun
 */
class ScreeningRunResource extends JsonResource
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
            'county' => $this->county_name,
            'state' => $this->state->value,
            'county_fips' => $this->county_fips,
            'status' => $this->status->value,
            'stage' => $this->stage,
            'progress' => $this->progress,
            'error' => $this->error,
            'result' => $this->result,
            'created_at' => $this->created_at?->toIso8601String(),
            'started_at' => $this->started_at?->toIso8601String(),
            'finished_at' => $this->finished_at?->toIso8601String(),
        ];
    }
}
