<?php

namespace App\Modules\Identity\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Tenant-owned role. Default roles are copied into each tenant at provisioning.
 *
 * @property string $id
 * @property string $key
 * @property string $name
 * @property bool $is_system
 */
class Role extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $fillable = ['key', 'name', 'description', 'is_system'];

    protected function casts(): array
    {
        return ['is_system' => 'boolean'];
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permissions')->withPivot('tenant_id');
    }

    public function auditLabel(): string
    {
        return $this->name;
    }
}
