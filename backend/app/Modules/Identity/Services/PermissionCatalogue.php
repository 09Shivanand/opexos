<?php

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Models\Permission;
use App\Modules\Identity\Models\Role;
use Illuminate\Support\Str;

/**
 * Keeps the permission catalogue and default roles in line with config/permissions.php.
 */
final class PermissionCatalogue
{
    public function __construct(private readonly PermissionResolver $resolver) {}

    /** Upsert the global catalogue. Returns the number of permissions. */
    public function syncCatalogue(): int
    {
        $rows = collect(config('permissions.catalogue'))->map(fn (array $p, string $key) => [
            'id' => (string) Str::uuid7(),
            'key' => $key,
            'module' => $p['module'],
            'description' => $p['description'],
            'created_at' => now(),
            'updated_at' => now(),
        ])->values()->all();

        Permission::query()->upsert($rows, ['key'], ['module', 'description', 'updated_at']);
        Permission::query()->whereNotIn('key', array_keys(config('permissions.catalogue')))->delete();

        return count($rows);
    }

    /**
     * Create missing default roles for the *current* tenant (call inside TenantContext::runAs)
     * and keep Tenant Admin holding the full catalogue. Existing customised roles are left alone.
     */
    public function seedTenantRoles(string $tenantId): void
    {
        $all = Permission::query()->pluck('id', 'key');

        foreach (config('permissions.roles') as $key => $definition) {
            $role = Role::query()->firstOrNew(['key' => $key]);
            $isNew = ! $role->exists;
            $role->fill(['name' => $role->name ?? $definition['name'], 'description' => $role->description ?? $definition['description'], 'is_system' => true]);
            $role->save();

            if ($isNew || $key === 'tenant_admin') {
                $keys = $definition['permissions'] === '*' ? $all->keys()->all() : $definition['permissions'];
                $role->permissions()->sync(
                    collect($keys)->mapWithKeys(fn ($k) => [$all[$k] => ['tenant_id' => $tenantId]])->all()
                );
            }
        }

        $this->resolver->flushTenant($tenantId);
    }
}
