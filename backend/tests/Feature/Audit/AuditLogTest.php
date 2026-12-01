<?php

namespace Tests\Feature\Audit;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Organization\Models\Organization;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    public function test_changes_are_audited_with_actor_diff_and_request_id(): void
    {
        [$tenant, $admin] = $this->makeTenant('acme');
        $this->actingAsUser($admin);

        $id = $this->postJson('/api/v1/organizations', ['code' => 'PAP', 'name' => 'Paper Co'])->json('data.id');
        $requestId = $this->patchJson("/api/v1/organizations/{$id}", ['name' => 'Paper Corp'])->headers->get('X-Request-Id');

        $logs = $this->getJson("/api/v1/audit-logs?filter[subject_id]={$id}")->assertOk()->json('data');
        $this->assertSame(['organization.updated', 'organization.created'], array_column($logs, 'event'));
        $this->assertSame(['name' => 'Paper Co'], $logs[0]['old_values']);
        $this->assertSame(['name' => 'Paper Corp'], $logs[0]['new_values']);
        $this->assertSame($admin->id, $logs[0]['actor']['id']);
        $this->assertSame($requestId, $logs[0]['request_id']);
        $this->assertSame('Paper Corp', $logs[0]['subject']['label']);
    }

    public function test_sensitive_attributes_are_never_audited(): void
    {
        [$tenant, $admin] = $this->makeTenant('acme');
        $this->actingAsUser($admin)->postJson('/api/v1/users', ['name' => 'New', 'email' => 'new@acme.test', 'password' => 'Secret-Password-1'])->assertCreated();

        $log = $this->inTenant($tenant, fn () => AuditLog::query()->where('event', 'user.created')->latest('created_at')->first());
        $this->assertArrayNotHasKey('password', $log->new_values);
        $this->assertSame('new@acme.test', $log->new_values['email']);
    }

    public function test_audit_logs_are_append_only_in_the_database(): void
    {
        [$tenant] = $this->makeTenant('acme');

        $this->expectException(QueryException::class);
        $this->expectExceptionMessageMatches('/append-only/');

        $this->inTenant($tenant, fn () => DB::table('audit_logs')->update(['event' => 'tampered']));
    }

    public function test_audit_logs_are_append_only_in_the_model(): void
    {
        [$tenant] = $this->makeTenant('acme');
        $log = $this->inTenant($tenant, fn () => AuditLog::query()->firstOrFail());

        $this->expectException(\LogicException::class);
        $this->inTenant($tenant, fn () => $log->delete());
    }

    public function test_role_and_permission_changes_are_audited(): void
    {
        [$tenant, $admin] = $this->makeTenant('acme');
        $consultant = $this->makeUser($tenant, 'consultant');
        $org = $this->inTenant($tenant, fn () => Organization::factory()->create());
        $roles = $this->inTenant($tenant, fn () => \App\Modules\Identity\Models\Role::query()->pluck('id', 'key'));

        $this->actingAsUser($admin)->putJson("/api/v1/users/{$consultant->id}/roles", [
            'roles' => [['role_id' => $roles['consultant']], ['role_id' => $roles['sme'], 'organization_id' => $org->id]],
        ])->assertOk();

        $log = $this->getJson('/api/v1/audit-logs?filter[event]=user.roles_changed')->json('data.0');
        $this->assertSame(['consultant'], $log['old_values']['roles']);
        $this->assertSame(['consultant', "sme@{$org->id}"], $log['new_values']['roles']);
    }
}
