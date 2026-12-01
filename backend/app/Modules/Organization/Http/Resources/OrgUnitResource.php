<?php

namespace App\Modules\Organization\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Modules\Organization\Models\OrgUnit */
class OrgUnitResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'organization_id' => $this->organization_id,
            'parent_id' => $this->parent_id,
            'level' => $this->whenLoaded('levelType', fn () => [
                'id' => $this->levelType->id,
                'code' => $this->levelType->code,
                'name' => $this->levelType->name,
            ]),
            'level_type_id' => $this->level_type_id,
            'code' => $this->code,
            'name' => $this->name,
            'description' => $this->description,
            'status' => $this->status,
            'depth' => $this->depth,
            'ancestor_ids' => $this->ancestorIds(),
            'sort_order' => $this->sort_order,
            'children_count' => $this->whenCounted('children'),
            'custom_fields' => (object) ($this->custom_fields ?? []),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
