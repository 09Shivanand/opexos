<?php

namespace App\Modules\Observation\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SamplingPlan extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $fillable = ['study_id', 'interval_seconds', 'randomised', 'seed', 'window_start', 'window_end', 'categories_scheme_id', 'created_by'];

    protected function casts(): array
    {
        return ['randomised' => 'boolean', 'window_start' => 'datetime', 'window_end' => 'datetime', 'seed' => 'integer', 'interval_seconds' => 'integer'];
    }

    public function slots(): HasMany
    {
        return $this->hasMany(SamplingSlot::class, 'plan_id')->orderBy('planned_at');
    }
}
