<?php

namespace App\Modules\Analysis\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Cached analysis of a study. Derived data: always recomputable from raw observations. */
class MetricSnapshot extends Model
{
    use BelongsToTenant, HasUuids;

    public $timestamps = false;

    protected $fillable = ['study_id', 'scope_key', 'metric', 'input_hash', 'stale', 'computed_at'];

    protected function casts(): array
    {
        return ['metric' => 'array', 'stale' => 'boolean', 'computed_at' => 'datetime'];
    }
}
