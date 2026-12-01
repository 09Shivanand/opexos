<?php

namespace App\Modules\Improvement\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An *estimated* opportunity attached to a finding (and optionally the recommendation that
 * captures it). The value is computed on the server from stated inputs and the method's
 * formula; it is never presented as a realised saving. Realised and validated values live on
 * benefits, against actions.
 *
 * @property array<string, mixed> $inputs
 */
class Opportunity extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const METHODS = ['labour', 'capacity', 'time', 'custom'];

    protected $fillable = ['organization_id', 'finding_id', 'recommendation_id', 'title', 'method', 'inputs', 'estimated_value', 'value_unit', 'currency', 'basis', 'status', 'created_by'];

    protected $attributes = ['status' => 'estimated'];

    protected function casts(): array
    {
        return ['inputs' => 'array', 'estimated_value' => 'float'];
    }

    public function finding(): BelongsTo
    {
        return $this->belongsTo(Finding::class);
    }

    public function auditLabel(): string
    {
        return $this->title;
    }
}
