<?php

namespace App\Modules\Kpi\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $code
 * @property string $name
 * @property string $formula
 * @property string $direction
 * @property float|null $target
 * @property float|null $warning
 * @property float|null $critical
 * @property array<string, mixed> $filters
 */
class KpiDefinition extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $fillable = ['code', 'name', 'description', 'unit', 'formula', 'aggregation', 'frequency', 'direction', 'target', 'warning', 'critical', 'display_format', 'filters', 'active', 'sort_order', 'template_key', 'is_customised', 'methodologies', 'industries', 'data_source'];

    protected $attributes = ['methodologies' => '[]', 'industries' => '[]', 'data_source' => 'observations', 'filters' => '{}', 'aggregation' => 'study', 'frequency' => 'on_change', 'direction' => 'lower_is_better', 'display_format' => 'number:1', 'active' => true];

    protected function casts(): array
    {
        return ['methodologies' => 'array', 'industries' => 'array', 'filters' => 'array', 'active' => 'boolean', 'is_customised' => 'boolean', 'target' => 'float', 'warning' => 'float', 'critical' => 'float', 'sort_order' => 'integer'];
    }

    /** Applies to a study of this methodology (no list = every methodology). */
    public function appliesTo(string $method): bool
    {
        return empty($this->methodologies) || in_array($method, $this->methodologies, true);
    }

    public function values(): HasMany
    {
        return $this->hasMany(KpiValue::class);
    }

    public function auditLabel(): string
    {
        return $this->name;
    }
}
