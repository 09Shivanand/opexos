<?php

namespace App\Modules\Operations\Http\Resources;

use App\Support\Settings\WorkspaceSettings;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Modules\Operations\Models\Operator */
class OperatorResource extends JsonResource
{
    public static function namesVisible(Request $request): bool
    {
        if (! $request->attributes->has('operator_names_visible')) {
            $request->attributes->set('operator_names_visible', ($request->user()?->hasPermission('operators.manage') ?? false)
                || (bool) app(WorkspaceSettings::class)->security()['show_operator_names']);
        }

        return (bool) $request->attributes->get('operator_names_visible');
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'organization_id' => $this->organization_id,
            'team_id' => $this->team_id,
            'team' => $this->whenLoaded('team', fn () => $this->team ? ['id' => $this->team->id, 'code' => $this->team->code, 'name' => $this->team->name] : null),
            'code' => $this->code,
            'display_name' => self::namesVisible($request) ? $this->display_name : null,
            'skill_level_value_id' => $this->skill_level_value_id,
            'skill_level' => $this->whenLoaded('skillLevel', fn () => $this->skillLevel ? ['id' => $this->skillLevel->id, 'label' => $this->skillLevel->label] : null),
            'active' => $this->active,
            'custom_fields' => (object) ($this->custom_fields ?? []),
        ];
    }
}
