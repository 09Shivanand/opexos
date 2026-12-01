<?php

namespace App\Modules\Improvement\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Files\Models\StoredFile;
use App\Modules\Identity\Models\User;
use App\Modules\Kpi\Models\KpiDefinition;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Expected and realised benefit of an action. Realised values need evidence to be verified. */
class Benefit extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $fillable = ['organization_id', 'action_id', 'kpi_definition_id', 'description', 'baseline', 'target', 'realised', 'unit', 'currency', 'annual_value', 'period', 'evidence_note', 'evidence_file_id', 'follow_up_study_id', 'created_by'];

    protected function casts(): array
    {
        return ['baseline' => 'float', 'target' => 'float', 'realised' => 'float', 'annual_value' => 'float', 'verified_at' => 'datetime'];
    }

    public function action(): BelongsTo
    {
        return $this->belongsTo(Action::class);
    }

    public function kpi(): BelongsTo
    {
        return $this->belongsTo(KpiDefinition::class, 'kpi_definition_id');
    }

    public function evidenceFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'evidence_file_id');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function hasEvidence(): bool
    {
        return filled($this->evidence_note) && ($this->evidence_file_id !== null || $this->follow_up_study_id !== null);
    }

    public function auditLabel(): string
    {
        return $this->description;
    }
}
