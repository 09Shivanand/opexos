<?php

namespace App\Modules\Reporting\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Identity\Models\User;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Written narrative for a report section (executive summary, methodology, findings
 * narrative, conclusion). Only approved text is printed. AI drafts start as drafts.
 */
class ReportNarrative extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const SECTIONS = ['executive_summary', 'methodology', 'findings_narrative', 'conclusion'];

    protected $fillable = ['scope_type', 'scope_id', 'section', 'content', 'origin', 'ai_interaction_id', 'status', 'updated_by'];

    protected $attributes = ['status' => 'draft', 'origin' => 'human'];

    protected function casts(): array
    {
        return ['approved_at' => 'datetime'];
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function auditLabel(): string
    {
        return str_replace('_', ' ', $this->section);
    }
}
