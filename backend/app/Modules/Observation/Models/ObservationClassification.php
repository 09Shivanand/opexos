<?php

namespace App\Modules\Observation\Models;

use App\Modules\Configuration\Models\ClassificationScheme;
use App\Modules\Configuration\Models\ClassificationValue;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * source: human (observer), default (process element default), ai (suggestion; counted in
 * analysis only once a reviewer accepted it through a correction).
 */
class ObservationClassification extends Model
{
    use BelongsToTenant, HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['observation_id', 'scheme_id', 'value_id', 'source', 'confidence', 'reason', 'ai_interaction_id', 'review_status', 'reviewed_by', 'reviewed_at'];

    protected function casts(): array
    {
        return ['confidence' => 'float', 'reviewed_at' => 'datetime'];
    }

    public function scheme(): BelongsTo
    {
        return $this->belongsTo(ClassificationScheme::class, 'scheme_id');
    }

    public function value(): BelongsTo
    {
        return $this->belongsTo(ClassificationValue::class, 'value_id');
    }

    public function observation(): BelongsTo
    {
        return $this->belongsTo(Observation::class);
    }
}
