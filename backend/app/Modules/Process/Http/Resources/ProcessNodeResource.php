<?php

namespace App\Modules\Process\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Modules\Process\Models\ProcessNode */
class ProcessNodeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'organization_id' => $this->organization_id,
            'parent_id' => $this->parent_id,
            'level_type_id' => $this->level_type_id,
            'level' => $this->whenLoaded('levelType', fn () => ['id' => $this->levelType->id, 'code' => $this->levelType->code, 'name' => $this->levelType->name, 'capturable' => $this->levelType->capturable]),
            'org_unit_id' => $this->org_unit_id,
            'code' => $this->code,
            'name' => $this->name,
            'description' => $this->description,
            'default_value_class_value_id' => $this->default_value_class_value_id,
            'default_observation_type_value_id' => $this->default_observation_type_value_id,
            'standard_time_ms' => $this->standard_time_ms,
            'status' => $this->status,
            'depth' => $this->depth,
            'ancestor_ids' => $this->ancestorIds(),
            'sort_order' => $this->sort_order,
            'children_count' => $this->whenCounted('children'),
            'template_node_key' => $this->template_node_key,
            'custom_fields' => (object) ($this->custom_fields ?? []),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
