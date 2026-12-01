<?php

namespace App\Modules\Improvement\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Modules\Improvement\Models\Finding */
class FindingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $request->user();

        return [
            'id' => $this->id,
            'organization_id' => $this->organization_id,
            'project_id' => $this->project_id,
            'study_id' => $this->study_id,
            'study' => $this->whenLoaded('study', fn () => ['id' => $this->study->id, 'code' => $this->study->code, 'name' => $this->study->name]),
            'title' => $this->title,
            'description' => $this->description,
            'category' => $this->whenLoaded('category', fn () => $this->category ? ['id' => $this->category->id, 'code' => $this->category->code, 'label' => $this->category->label] : null),
            'severity' => $this->whenLoaded('severity', fn () => $this->severity ? ['id' => $this->severity->id, 'code' => $this->severity->code, 'label' => $this->severity->label, 'semantic' => $this->severity->semantic] : null),
            'category_value_id' => $this->category_value_id,
            'severity_value_id' => $this->severity_value_id,
            'root_cause' => $this->root_cause,
            'root_cause_status' => $this->root_cause_status,
            'confidence' => $this->confidence,
            'opportunities' => $this->whenLoaded('opportunities', fn () => $this->opportunities->map(fn ($o) => \App\Modules\Improvement\Http\Controllers\OpportunityController::toArray($o))->values()),
            'kpi_impact' => $this->kpi_impact,
            'kpi' => $this->whenLoaded('kpi', fn () => $this->kpi ? ['id' => $this->kpi->id, 'code' => $this->kpi->code, 'name' => $this->kpi->name] : null),
            'owner' => $this->whenLoaded('owner', fn () => $this->owner ? ['id' => $this->owner->id, 'name' => $this->owner->name] : null),
            'author' => $this->whenLoaded('author', fn () => $this->author ? ['id' => $this->author->id, 'name' => $this->author->name] : null),
            'status' => $this->status,
            'origin' => $this->origin,
            'ai_interaction_id' => $this->ai_interaction_id,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'reviewed_by' => $this->whenLoaded('reviewer', fn () => $this->reviewer ? ['id' => $this->reviewer->id, 'name' => $this->reviewer->name] : null),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'review_note' => $this->review_note,
            'evidence_count' => $this->evidence_count ?? $this->whenLoaded('evidence', fn () => $this->evidence->count()),
            'evidence' => $this->whenLoaded('evidence', fn () => $this->evidence->map(fn ($e) => [
                'id' => $e->id, 'type' => $e->type, 'reference_id' => $e->reference_id, 'metric_key' => $e->metric_key,
                'snapshot' => $e->snapshot, 'note' => $e->note, 'created_at' => $e->created_at->toIso8601String(),
            ])->values()),
            'recommendations' => $this->whenLoaded('recommendations', fn () => RecommendationResource::collection($this->recommendations)->resolve($request)),
            'can' => $user ? [
                'update' => $user->can('update', $this->resource),
                'submit' => $user->can('submit', $this->resource),
                'review' => $user->can('review', $this->resource),
                'close' => $user->can('close', $this->resource),
                'recommend' => $user->can('create', [\App\Modules\Improvement\Models\Recommendation::class, $this->resource]),
            ] : null,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
