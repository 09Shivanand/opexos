<?php

namespace App\Modules\Engagement\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Modules\Engagement\Models\Study */
class StudyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $captured = $this->resource->getAttribute('valid_observations_count');
        $user = $request->user();

        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'project' => $this->whenLoaded('project', fn () => ['id' => $this->project->id, 'code' => $this->project->code, 'name' => $this->project->name, 'status' => $this->project->status]),
            'organization_id' => $this->organization_id,
            'code' => $this->code,
            'name' => $this->name,
            'method' => $this->method,
            'method_info' => ($m = \App\Modules\Methodology\MethodologyRegistry::find($this->method)) ? ['key' => $m->key, 'code' => $m->code(), 'name' => $m->name(), 'analyses' => $m->analyses(), 'capture_modes' => $m->captureModes(), 'report_template' => $m->reportTemplate()] : null,
            'study_type_value_id' => $this->study_type_value_id,
            'study_type' => $this->whenLoaded('studyType', fn () => $this->studyType ? ['id' => $this->studyType->id, 'label' => $this->studyType->label] : null),
            'org_unit_id' => $this->org_unit_id,
            'org_unit' => $this->whenLoaded('orgUnit', fn () => ['id' => $this->orgUnit->id, 'code' => $this->orgUnit->code, 'name' => $this->orgUnit->name]),
            'process_node_id' => $this->process_node_id,
            'process_node' => $this->whenLoaded('processNode', fn () => $this->processNode ? ['id' => $this->processNode->id, 'code' => $this->processNode->code, 'name' => $this->processNode->name] : null),
            'objective' => $this->objective,
            'scope' => $this->scope,
            'methodology' => $this->methodology,
            'planned_observation_count' => $this->planned_observation_count,
            'captured_observation_count' => $captured === null ? null : (int) $captured,
            'progress' => $captured === null || $this->planned_observation_count === 0 ? null : min(1, round($captured / $this->planned_observation_count, 3)),
            'status' => $this->status,
            'starts_on' => $this->starts_on?->toDateString(),
            'ends_on' => $this->ends_on?->toDateString(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'settings' => (object) ($this->settings ?? []),
            'custom_fields' => (object) ($this->custom_fields ?? []),
            'members' => $this->whenLoaded('members', fn () => $this->members->map(fn ($m) => ['id' => $m->id, 'user_id' => $m->user_id, 'name' => $m->user?->name, 'role' => $m->role])->values()),
            'batches' => $this->whenLoaded('batches', fn () => $this->batches->map(fn ($b) => ['id' => $b->id, 'batch_no' => $b->batch_no, 'product' => $b->product, 'status' => $b->status])->values()),
            'my_role' => $user ? $this->whenLoaded('members', fn () => $this->members->firstWhere('user_id', $user->id)?->role) : null,
            'results_visible' => $user ? $this->resource->resultsVisibleTo($user) : false,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
