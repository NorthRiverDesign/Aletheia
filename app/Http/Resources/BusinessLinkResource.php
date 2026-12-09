<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\BusinessLink;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin BusinessLink
 */
class BusinessLinkResource extends JsonResource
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
            'kind' => ['value' => $this->kind->value, 'label' => $this->kind->label()],
            'role' => $this->role,
            'name' => $this->name,
            'street' => $this->street,
            'city' => $this->city,
            'state' => $this->state?->value,
            'zip5' => $this->zip5,
            'detail' => $this->detail,
            'source_url' => $this->source_url,
            'origin' => ['value' => $this->origin->value, 'label' => $this->origin->label()],
            'verified' => $this->verified_at !== null,
        ];
    }
}
