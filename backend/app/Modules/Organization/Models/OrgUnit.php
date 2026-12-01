<?php

namespace App\Modules\Organization\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A node of a customer's organizational hierarchy. One table for every level; the level
 * is data (OrgLevelType). `path` is the materialised list of ancestor ids incl. self.
 *
 * @property string $id
 * @property string $organization_id
 * @property string|null $parent_id
 * @property string $level_type_id
 * @property string $code
 * @property string $name
 * @property string $path
 * @property int $depth
 * @property array<string, mixed> $custom_fields
 */
class OrgUnit extends Model
{
    use Auditable, BelongsToTenant, HasUuids, SoftDeletes;

    protected $fillable = ['organization_id', 'parent_id', 'level_type_id', 'code', 'name', 'description', 'status', 'sort_order', 'custom_fields'];

    protected $attributes = ['status' => 'active', 'custom_fields' => '{}', 'sort_order' => 0];

    protected array $auditExclude = ['path', 'depth'];

    protected function casts(): array
    {
        return [
            'custom_fields' => 'array',
            'depth' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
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
        return $this->belongsTo(OrgLevelType::class, 'level_type_id');
    }

    /** @return list<string> ancestor ids from the root, excluding self */
    public function ancestorIds(): array
    {
        $ids = array_values(array_filter(explode('/', $this->path)));
        array_pop($ids);

        return $ids;
    }

    public function isAncestorOf(self $other): bool
    {
        return $other->id !== $this->id && str_starts_with($other->path, $this->path);
    }

    public function auditLabel(): string
    {
        return $this->code.' — '.$this->name;
    }
}
