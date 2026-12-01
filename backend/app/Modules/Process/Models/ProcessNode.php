<?php

namespace App\Modules\Process\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Organization\Models\OrgUnit;
use App\Support\Tenancy\BelongsToTenant;
use App\Support\Tree\TreeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A node of a process map (process → sub-process → activity → task → step, in the
 * customer's own words). organization_id null = workspace library.
 *
 * @property string $id
 * @property string|null $organization_id
 * @property string $path
 * @property int $depth
 * @property int|null $standard_time_ms
 */
class ProcessNode extends Model
{
    use Auditable, BelongsToTenant, HasUuids, SoftDeletes;

    protected $fillable = ['organization_id', 'parent_id', 'level_type_id', 'org_unit_id', 'code', 'name', 'description', 'default_value_class_value_id', 'default_observation_type_value_id', 'standard_time_ms', 'status', 'sort_order', 'custom_fields', 'template_node_key'];

    protected $attributes = ['status' => 'active', 'custom_fields' => '{}', 'sort_order' => 0];

    protected array $auditExclude = ['path', 'depth'];

    protected function casts(): array
    {
        return ['custom_fields' => 'array', 'depth' => 'integer', 'sort_order' => 'integer', 'standard_time_ms' => 'integer'];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function levelType(): BelongsTo
    {
        return $this->belongsTo(ProcessLevelType::class, 'level_type_id');
    }

    public function orgUnit(): BelongsTo
    {
        return $this->belongsTo(OrgUnit::class);
    }

    /** @return list<string> */
    public function ancestorIds(): array
    {
        return TreeService::ancestorIds($this->path);
    }

    /** The node and everything beneath it. */
    public function scopeSubtreeOf(Builder $query, self $root): Builder
    {
        return $query->where('path', 'like', str_replace(['%', '_'], ['\%', '\_'], $root->path).'%');
    }

    public function auditLabel(): string
    {
        return "{$this->code} — {$this->name}";
    }
}
