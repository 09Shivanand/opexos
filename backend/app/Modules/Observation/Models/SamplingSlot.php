<?php

namespace App\Modules\Observation\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class SamplingSlot extends Model
{
    use BelongsToTenant, HasUuids;

    public $timestamps = false;

    protected $fillable = ['plan_id', 'planned_at', 'observation_id', 'status'];

    protected function casts(): array
    {
        return ['planned_at' => 'datetime'];
    }
}
