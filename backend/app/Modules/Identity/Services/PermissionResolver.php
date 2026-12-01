<?php

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Models\User;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\DB;

/**
 * Resolves a user's effective permissions with optional organization scoping:
 *
 *   ['org_units.view' => null]            unrestricted
 *   ['org_units.view' => ['<org-uuid>']]  only for these customer organizations
 *
 * Results are cached per user and invalidated by bumping a per-tenant version whenever
 * roles, role permissions or assignments change (see flushTenant()).
 */
final class PermissionResolver
{
    private const TTL_SECONDS = 600;

    /** @var array<string, array<string, list<string>|null>> */
    private array $memo = [];

    public function __construct(private readonly Cache $cache) {}

    /** @return array<string, list<string>|null> */
    public function for(User $user): array
    {
        if ($user->tenant_id === null) {
            return []; // platform admins hold no tenant permissions
        }

        $key = sprintf('perm:%s:%s:v%d', $user->tenant_id, $user->getKey(), $this->version($user->tenant_id));

        return $this->memo[$key] ??= $this->cache->remember($key, self::TTL_SECONDS, fn () => $this->load($user));
    }

    public function allows(User $user, string $permission, ?string $organizationId = null): bool
    {
        $map = $this->for($user);
        if (! array_key_exists($permission, $map)) {
            return false;
        }

        $scope = $map[$permission];

        return $scope === null || $organizationId === null || in_array($organizationId, $scope, true);
    }

    /** @return list<string>|null */
    public function organizationScope(User $user, string $permission): ?array
    {
        $map = $this->for($user);

        // Note: null (unrestricted) must not be confused with "not granted" (empty list).
        return array_key_exists($permission, $map) ? $map[$permission] : [];
    }

    public function flushTenant(string $tenantId): void
    {
        $versionKey = $this->versionKey($tenantId);
        if (! $this->cache->has($versionKey)) {
            $this->cache->forever($versionKey, 1);
        }
        $this->cache->increment($versionKey);
        $this->memo = [];
    }

    /** @return array<string, list<string>|null> */
    private function load(User $user): array
    {
        $rows = DB::table('user_roles')
            ->join('role_permissions', 'role_permissions.role_id', '=', 'user_roles.role_id')
            ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->where('user_roles.user_id', $user->getKey())
            ->where('user_roles.tenant_id', $user->tenant_id)
            ->get(['permissions.key', 'user_roles.organization_id']);

        $map = [];
        foreach ($rows as $row) {
            if ($row->organization_id === null) {
                $map[$row->key] = null;

                continue;
            }
            if (array_key_exists($row->key, $map) && $map[$row->key] === null) {
                continue; // already unrestricted
            }
            $map[$row->key] ??= [];
            if (! in_array($row->organization_id, $map[$row->key], true)) {
                $map[$row->key][] = $row->organization_id;
            }
        }
        ksort($map);

        return $map;
    }

    private function version(string $tenantId): int
    {
        return (int) $this->cache->get($this->versionKey($tenantId), 1);
    }

    private function versionKey(string $tenantId): string
    {
        return 'permver:'.$tenantId;
    }
}
