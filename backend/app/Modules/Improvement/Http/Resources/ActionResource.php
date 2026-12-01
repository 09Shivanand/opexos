<?php

namespace App\Modules\Improvement\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Modules\Improvement\Models\Action */
class ActionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $request->user();

        return [
            'id' => $this->id,
            'organization_id' => $this->organization_id,
            'recommendation_id' => $this->recommendation_id,
            'recommendation' => $this->whenLoaded('recommendation', fn () => [
                'id' => $this->recommendation->id, 'title' => $this->recommendation->title, 'finding_id' => $this->recommendation->finding_id,
                'project_id' => $this->recommendation->relationLoaded('finding') ? $this->recommendation->finding?->project_id : null,
            ]),
            'title' => $this->title,
            'description' => $this->description,
            'owner' => $this->owner_id ? ['id' => $this->owner_id, 'name' => $this->relationLoaded('owner') ? $this->owner?->name : null] : ($this->owner_name ? ['id' => null, 'name' => $this->owner_name] : null),
            'due_on' => $this->due_on?->toDateString(),
            'status' => $this->status,
            'priority' => $this->priority,
            'blocked_reason' => $this->blocked_reason,
            'closed_at' => $this->closed_at?->toIso8601String(),
            'overdue' => $this->isOverdue(),
            'days_overdue' => $this->isOverdue() ? (int) $this->due_on->diffInDays(today()) : 0,
            'validation_note' => $this->validation_note,
            'completed_at' => $this->completed_at?->toIso8601String(),
            'verified_at' => $this->verified_at?->toIso8601String(),
            'verified_by' => $this->whenLoaded('verifier', fn () => $this->verifier ? ['id' => $this->verifier->id, 'name' => $this->verifier->name] : null),
            'benefits' => $this->whenLoaded('benefits', fn () => BenefitResource::collection($this->benefits)->resolve($request)),
            'can' => $user ? [
                'update' => $user->can('update', $this->resource),
                'transition' => $user->can('transition', $this->resource),
                'verify' => $user->can('verify', $this->resource),
                'close' => $user->can('close', $this->resource),
                'comment' => $user->can('comment', $this->resource),
            ] : null,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
