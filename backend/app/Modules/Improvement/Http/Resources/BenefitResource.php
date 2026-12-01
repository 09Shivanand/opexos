<?php

namespace App\Modules\Improvement\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Modules\Improvement\Models\Benefit */
class BenefitResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'action_id' => $this->action_id,
            'kpi_definition_id' => $this->kpi_definition_id,
            'kpi' => $this->whenLoaded('kpi', fn () => $this->kpi ? ['id' => $this->kpi->id, 'code' => $this->kpi->code, 'name' => $this->kpi->name, 'unit' => $this->kpi->unit] : null),
            'description' => $this->description,
            'baseline' => $this->baseline,
            'target' => $this->target,
            'realised' => $this->realised,
            'unit' => $this->unit,
            'currency' => $this->currency,
            'annual_value' => $this->annual_value,
            'period' => $this->period,
            'evidence_note' => $this->evidence_note,
            'evidence_file' => $this->evidence_file_id ? ['id' => $this->evidence_file_id, 'name' => $this->relationLoaded('evidenceFile') ? $this->evidenceFile?->original_name : null] : null,
            'follow_up_study_id' => $this->follow_up_study_id,
            'has_evidence' => $this->hasEvidence(),
            'verified' => $this->verified_at !== null,
            'verified_at' => $this->verified_at?->toIso8601String(),
            'verified_by' => $this->whenLoaded('verifier', fn () => $this->verifier ? ['id' => $this->verifier->id, 'name' => $this->verifier->name] : null),
        ];
    }
}
