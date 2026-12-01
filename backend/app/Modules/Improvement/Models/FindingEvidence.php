<?php

namespace App\Modules\Improvement\Models;

use App\Modules\Identity\Models\User;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One piece of evidence with a frozen snapshot of what it showed when it was linked. */
class FindingEvidence extends Model
{
    use BelongsToTenant, HasUuids;

    public const UPDATED_AT = null;

    public const TYPES = ['observation', 'metric', 'attachment', 'kpi_value', 'pattern'];

    protected $table = 'finding_evidence';

    protected $fillable = ['finding_id', 'type', 'reference_id', 'metric_key', 'snapshot', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['snapshot' => 'array', 'created_at' => 'datetime'];
    }

    public function finding(): BelongsTo
    {
        return $this->belongsTo(Finding::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
