<?php

namespace App\Modules\Engagement\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Modules\Engagement\Models\Project */
class ProjectResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'organization_id' => $this->organization_id,
            'organization' => $this->whenLoaded('organization', fn () => ['id' => $this->organization->id, 'code' => $this->organization->code, 'name' => $this->organization->name]),
            'code' => $this->code,
            'name' => $this->name,
            'objective' => $this->objective,
            'scope' => $this->scope,
            'primary_org_unit_id' => $this->primary_org_unit_id,
            'primary_org_unit' => $this->whenLoaded('primaryOrgUnit', fn () => $this->primaryOrgUnit ? ['id' => $this->primaryOrgUnit->id, 'name' => $this->primaryOrgUnit->name] : null),
            'manager_id' => $this->manager_id,
            'manager' => $this->whenLoaded('manager', fn () => $this->manager ? ['id' => $this->manager->id, 'name' => $this->manager->name] : null),
            'status' => $this->status,
            'starts_on' => $this->starts_on?->toDateString(),
            'ends_on' => $this->ends_on?->toDateString(),
            'budget_amount' => $this->budget_amount,
            'budget_currency' => $this->budget_currency,
            'studies_count' => $this->whenCounted('studies'),
            'active_studies_count' => $this->when(isset($this->active_studies_count), fn () => (int) $this->active_studies_count),
            'members' => $this->whenLoaded('members', fn () => $this->members->map(fn ($m) => ['id' => $m->id, 'user_id' => $m->user_id, 'name' => $m->user?->name, 'email' => $m->user?->email, 'role' => $m->role])->values()),
            'milestones' => $this->whenLoaded('milestones', fn () => $this->milestones->map(fn ($m) => ['id' => $m->id, 'name' => $m->name, 'due_on' => $m->due_on->toDateString(), 'completed_at' => $m->completed_at?->toIso8601String(), 'overdue' => ! $m->completed_at && $m->due_on->isPast()])->values()),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
