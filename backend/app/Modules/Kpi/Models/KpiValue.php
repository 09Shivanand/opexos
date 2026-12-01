<?php

namespace App\Modules\Kpi\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KpiValue extends Model
{
    use BelongsToTenant, HasUuids;

    public $timestamps = false;

    protected $fillable = ['kpi_definition_id', 'scope_type', 'scope_id', 'period_start', 'period_end', 'value', 'status', 'inputs', 'inputs_hash', 'computed_at'];

    protected function casts(): array
    {
        return ['value' => 'float', 'inputs' => 'array', 'computed_at' => 'datetime', 'period_start' => 'date', 'period_end' => 'date'];
    }

    public function definition(): BelongsTo
    {
        return $this->belongsTo(KpiDefinition::class, 'kpi_definition_id');
    }
}
