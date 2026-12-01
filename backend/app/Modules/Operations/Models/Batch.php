<?php

namespace App\Modules\Operations\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Organization\Models\OrgUnit;
use App\Support\Authorization\ScopesToOrganizations;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A production batch / lot / campaign run. Several studies may reference one batch and one
 * study may cover several batches (observations carry batch_id).
 */
class Batch extends Model
{
    use Auditable, BelongsToTenant, HasUuids, ScopesToOrganizations, SoftDeletes;

    public const STATUSES = ['planned', 'in_progress', 'completed', 'cancelled'];

    protected $fillable = ['organization_id', 'org_unit_id', 'batch_no', 'product', 'campaign', 'stage', 'planned_start', 'started_at', 'ended_at', 'status', 'custom_fields'];

    protected $attributes = ['custom_fields' => '{}', 'status' => 'planned'];

    protected function casts(): array
    {
        return ['custom_fields' => 'array', 'planned_start' => 'datetime', 'started_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    public function orgUnit(): BelongsTo
    {
        return $this->belongsTo(OrgUnit::class);
    }

    /** Derived, never stored. */
    public function durationMinutes(): ?float
    {
        if (! $this->started_at) {
            return null;
        }
        $end = $this->ended_at ?? ($this->status === 'in_progress' ? now() : null);

        return $end ? round($this->started_at->diffInSeconds($end) / 60, 1) : null;
    }

    public function auditLabel(): string
    {
        return $this->batch_no;
    }
}
