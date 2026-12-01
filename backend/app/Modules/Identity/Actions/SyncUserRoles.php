<?php

namespace App\Modules\Identity\Actions;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\PermissionResolver;
use App\Support\Exceptions\DomainRuleViolation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Replaces a user's role assignments. Guards against locking the workspace out by removing
 * the last unrestricted Tenant Admin.
 */
final class SyncUserRoles
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly PermissionResolver $permissions,
    ) {}

    /**
     * @param  list<array{role_id: string, organization_id?: string|null}>  $assignments
     */
    public function handle(User $user, array $assignments): User
    {
        return DB::transaction(function () use ($user, $assignments) {
            $before = $this->snapshot($user);

            $roleIds = array_values(array_unique(array_column($assignments, 'role_id')));
            $roles = Role::query()->whereIn('id', $roleIds)->get()->keyBy('id');

            DB::table('user_roles')->where('user_id', $user->id)->delete();

            $seen = [];
            foreach ($assignments as $assignment) {
                $role = $roles->get($assignment['role_id']) ?? throw new DomainRuleViolation('Unknown role.', 'unknown_role');
                $orgId = $assignment['organization_id'] ?? null;
                if ($role->key === 'tenant_admin' && $orgId !== null) {
                    throw new DomainRuleViolation('The Tenant Admin role cannot be limited to one organization.', 'invalid_role_scope');
                }
                $dedupe = $role->id.'|'.$orgId;
                if (isset($seen[$dedupe])) {
                    continue;
                }
                $seen[$dedupe] = true;

                DB::table('user_roles')->insert([
                    'id' => (string) Str::uuid7(),
                    'tenant_id' => $user->tenant_id,
                    'user_id' => $user->id,
                    'role_id' => $role->id,
                    'organization_id' => $orgId,
                    'created_at' => now(),
                ]);
            }

            $this->assertTenantKeepsAnAdmin($user->tenant_id);
            $this->permissions->flushTenant($user->tenant_id);

            $user->unsetRelation('roles');
            $after = $this->snapshot($user);
            if ($before !== $after) {
                $this->audit->record('user.roles_changed', $user, ['roles' => $before], ['roles' => $after]);
            }

            return $user->load('roles');
        });
    }

    public function assertTenantKeepsAnAdmin(string $tenantId): void
    {
        $admins = DB::table('user_roles')
            ->join('roles', 'roles.id', '=', 'user_roles.role_id')
            ->join('users', 'users.id', '=', 'user_roles.user_id')
            ->where('user_roles.tenant_id', $tenantId)
            ->where('roles.key', 'tenant_admin')
            ->whereNull('user_roles.organization_id')
            ->where('users.status', User::STATUS_ACTIVE)
            ->whereNull('users.deleted_at')
            ->count();

        if ($admins === 0) {
            throw new DomainRuleViolation('The workspace must keep at least one active Tenant Admin.', 'last_tenant_admin');
        }
    }

    /** @return list<string> */
    private function snapshot(User $user): array
    {
        return DB::table('user_roles')
            ->join('roles', 'roles.id', '=', 'user_roles.role_id')
            ->where('user_roles.user_id', $user->id)
            ->orderBy('roles.key')->orderBy('user_roles.organization_id')
            ->get(['roles.key', 'user_roles.organization_id'])
            ->map(fn ($r) => $r->organization_id ? "{$r->key}@{$r->organization_id}" : $r->key)
            ->all();
    }
}
