<?php

namespace App\Modules\Improvement\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Modules\Improvement\Models\Recommendation */
class RecommendationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $request->user();

        return [
            'id' => $this->id,
            'organization_id' => $this->organization_id,
            'finding_id' => $this->finding_id,
            'finding' => $this->whenLoaded('finding', fn () => ['id' => $this->finding->id, 'title' => $this->finding->title, 'study_id' => $this->finding->study_id, 'project_id' => $this->finding->project_id]),
            'title' => $this->title,
            'rationale' => $this->rationale,
            'expected_impact' => $this->expected_impact,
            'impact_value' => $this->impact_value,
            'impact_unit' => $this->impact_unit,
            'impact_currency' => $this->impact_currency,
            'effort' => $this->effort,
            'priority' => $this->priority,
            'risk' => $this->risk,
            'category_value_id' => $this->category_value_id,
            'category' => $this->whenLoaded('category', fn () => $this->category ? ['id' => $this->category->id, 'code' => $this->category->code, 'label' => $this->category->label] : null),
            'ai_generated' => $this->origin === 'ai',
            'human_approved' => in_array($this->status, ['approved', 'implemented'], true) && $this->approved_by !== null,
            'owner' => $this->whenLoaded('owner', fn () => $this->owner ? ['id' => $this->owner->id, 'name' => $this->owner->name] : null),
            'owner_id' => $this->owner_id,
            'status' => $this->status,
            'origin' => $this->origin,
            'ai_interaction_id' => $this->ai_interaction_id,
            'confidence' => $this->confidence,
            'assumptions' => $this->assumptions,
            'evidence_refs' => $this->evidence_refs,
            'review_note' => $this->review_note,
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'approved_at' => $this->approved_at?->toIso8601String(),
            'actions_count' => $this->actions_count ?? null,
            'actions' => $this->whenLoaded('actions', fn () => ActionResource::collection($this->actions)->resolve($request)),
            'can' => $user ? [
                'update' => $user->can('update', $this->resource),
                'review' => $user->can('review', $this->resource),
                'approve' => $user->can('approve', $this->resource),
                'add_action' => $user->can('create', [\App\Modules\Improvement\Models\Action::class, $this->resource]),
            ] : null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
