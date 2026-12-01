<?php

namespace App\Modules\Tenancy\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Modules\Tenancy\Models\Tenant */
class TenantResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            'status' => $this->status,
            'is_demo' => $this->is_demo,
            'locale' => $this->locale,
            'timezone' => $this->timezone,
            'currency' => $this->currency,
            'unit_system' => $this->unit_system,
            'date_format' => $this->date_format,
            'branding' => (object) ($this->branding ?? []),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
