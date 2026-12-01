<?php

namespace App\Modules\Analysis\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A pattern found by a deterministic detector (the statement and figures are computed, not
 * written by AI). AI may add an explanation and hypotheses, which stay labelled as such.
 *
 * @property string $status open|dismissed|converted
 * @property array<string, mixed> $figures
 * @property list<array<string, mixed>> $evidence_refs
 */
class StudyPattern extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $fillable = ['study_id', 'detector', 'fingerprint', 'title', 'statement', 'figures', 'evidence_refs', 'score', 'explanation', 'hypotheses', 'ai_interaction_id', 'status', 'finding_id', 'detected_at'];

    protected $attributes = ['status' => 'open', 'hypotheses' => '[]'];

    protected function casts(): array
    {
        return ['figures' => 'array', 'evidence_refs' => 'array', 'hypotheses' => 'array', 'score' => 'float', 'detected_at' => 'datetime'];
    }

    public function auditLabel(): string
    {
        return $this->title;
    }
}
