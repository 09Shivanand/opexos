<?php

namespace App\Modules\Observation\Http\Resources;

use App\Modules\Operations\Http\Resources\OperatorResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Modules\Observation\Models\Observation */
class ObservationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'study_id' => $this->study_id,
            'session_id' => $this->session_id,
            'observer' => $this->whenLoaded('observer', fn () => ['id' => $this->observer->id, 'name' => $this->observer->name]),
            'observer_id' => $this->observer_id,
            'process_node_id' => $this->process_node_id,
            'study_element_id' => $this->study_element_id,
            'process_map_step_id' => $this->process_map_step_id,
            'element' => $this->process_map_step_id && $this->relationLoaded('processMapStep') && $this->processMapStep
                ? ['code' => $this->processMapStep->code, 'name' => $this->processMapStep->name, 'type' => $this->processMapStep->type]
                : ($this->processNode ? ['code' => $this->processNode->code, 'name' => $this->processNode->name] : ($this->studyElement ? ['code' => null, 'name' => $this->studyElement->name] : null)),
            'case_ref' => $this->case_ref,
            'operator' => $this->whenLoaded('operator', fn () => $this->operator ? ['id' => $this->operator->id, 'code' => $this->operator->code, 'display_name' => OperatorResource::namesVisible($request) ? $this->operator->display_name : null] : null),
            'operator_id' => $this->operator_id,
            'team_id' => $this->team_id,
            'shift' => $this->whenLoaded('shift', fn () => $this->shift ? ['id' => $this->shift->id, 'code' => $this->shift->code, 'name' => $this->shift->name] : null),
            'shift_id' => $this->shift_id,
            'batch' => $this->whenLoaded('batch', fn () => $this->batch ? ['id' => $this->batch->id, 'batch_no' => $this->batch->batch_no] : null),
            'batch_id' => $this->batch_id,
            'equipment_id' => $this->equipment_id,
            'location_id' => $this->location_id,
            'location' => $this->whenLoaded('location', fn () => $this->location ? ['id' => $this->location->id, 'code' => $this->location->code, 'name' => $this->location->name] : null),
            'distance_m' => $this->distance_m,
            'reject_quantity' => $this->reject_quantity,
            'material' => $this->material,
            'cycle_no' => $this->cycle_no,
            'started_at' => $this->started_at?->format('Y-m-d\TH:i:s.vP'),
            'ended_at' => $this->ended_at?->format('Y-m-d\TH:i:s.vP'),
            'duration_ms' => $this->duration_ms,
            'performance_rating' => $this->performance_rating,
            'quantity' => $this->quantity,
            'unit' => $this->unit,
            'notes' => $this->notes,
            'tags' => $this->tags ?? [],
            'classifications' => $this->whenLoaded('classifications', fn () => $this->classifications->map(fn ($c) => [
                'id' => $c->id, 'scheme_id' => $c->scheme_id, 'value_id' => $c->value_id, 'source' => $c->source,
                'label' => $c->relationLoaded('value') ? $c->value?->label : null,
                'confidence' => $c->confidence, 'review_status' => $c->review_status,
            ])->values()),
            'attachments_count' => $this->whenCounted('attachments'),
            'client_uuid' => $this->client_uuid,
            'status' => $this->status,
            'supersedes_id' => $this->supersedes_id,
            'correction_reason' => $this->correction_reason,
            'voided_reason' => $this->voided_reason,
            'data_quality' => $this->data_quality,
            'data_quality_reason' => $this->data_quality_reason,
            'captured_at' => $this->captured_at?->toIso8601String(),
            'submitted_at' => $this->submitted_at?->toIso8601String(),
        ];
    }
}
