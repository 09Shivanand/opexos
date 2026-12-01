<?php

namespace App\Modules\Identity\Actions;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Models\Permission;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Services\PermissionResolver;
use App\Support\Exceptions\DomainRuleViolation;
use Illuminate\Support\Facades\DB;

final class SyncRolePermissions
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly PermissionResolver $resolver,
    ) {}

    /** @param list<string> $permissionKeys */
    public function handle(Role $role, array $permissionKeys): Role
    {
        if ($role->key === 'tenant_admin') {
            throw new DomainRuleViolation('The Tenant Admin role always holds every permission and cannot be edited.', 'role_locked');
        }

        return DB::transaction(function () use ($role, $permissionKeys) {
            $before = $role->permissions()->orderBy('key')->pluck('key')->all();
            $permissions = Permission::query()->whereIn('key', array_unique($permissionKeys))->get();

            $role->permissions()->sync(
                $permissions->mapWithKeys(fn ($p) => [$p->id => ['tenant_id' => $role->tenant_id]])->all()
            );

            $after = $permissions->pluck('key')->sort()->values()->all();
            if ($before !== $after) {
                $this->audit->record('role.permissions_changed', $role, ['permissions' => $before], ['permissions' => $after]);
            }
            $this->resolver->flushTenant($role->tenant_id);

            return $role->load('permissions');
        });
    }
}
