<?php

namespace App\Modules\Organization\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Support\Tenancy\BelongsToTenant;
use Database\Factories\OrganizationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A customer organization inside a workspace. A consulting tenant has many; an enterprise
 * tenant usually has one (itself).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $code
 * @property string $name
 * @property string $status
 */
class Organization extends Model
{
    use Auditable, BelongsToTenant, HasFactory, HasUuids, SoftDeletes;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_ARCHIVED = 'archived';

    protected $fillable = ['code', 'name', 'industry_code', 'description', 'status'];

    protected $attributes = ['status' => self::STATUS_ACTIVE];

    protected static function newFactory(): OrganizationFactory
    {
        return OrganizationFactory::new();
    }

    public function orgUnits(): HasMany
    {
        return $this->hasMany(OrgUnit::class);
    }

    /**
     * Restrict to the organizations a permission is granted for (null = all).
     *
     * @param  list<string>|null  $scope
     */
    public function scopeWithinScope(Builder $query, ?array $scope, string $column = 'id'): Builder
    {
        return $scope === null ? $query : $query->whereIn($query->qualifyColumn($column), $scope);
    }

    public function auditLabel(): string
    {
        return $this->name;
    }
}
