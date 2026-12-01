<?php

namespace Tests\Feature\Tenancy;

use App\Modules\Organization\Models\Organization;
use App\Support\Exceptions\MissingTenantContext;
use App\Support\Tenancy\TenantScope;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Proves the database enforces isolation on its own - even if application code forgets
 * the tenant scope or bypasses Eloquent entirely.
 */
class RowLevelSecurityTest extends TestCase
{
    public function test_the_database_role_is_subject_to_row_level_security(): void
    {
        $role = DB::selectOne('select rolsuper, rolbypassrls from pg_roles where rolname = current_user');
        $this->assertFalse($role->rolsuper, 'Tests must run as a non-superuser, otherwise RLS is bypassed.');
        $this->assertFalse($role->rolbypassrls);
    }

    public function test_rls_hides_other_tenants_rows_even_without_the_application_scope(): void
    {
        [$a] = $this->makeTenant('tenant-a');
        [$b] = $this->makeTenant('tenant-b');
        $this->inTenant($a, fn () => Organization::factory()->count(2)->create());
        $this->inTenant($b, fn () => Organization::factory()->count(3)->create());

        $this->inTenant($a, function () {
            $this->assertSame(2, Organization::query()->withoutGlobalScope(TenantScope::class)->count());
            $this->assertSame(2, DB::table('organizations')->count());
        });
    }

    public function test_without_a_tenant_context_the_database_returns_nothing(): void
    {
        [$a] = $this->makeTenant('tenant-a');
        $this->inTenant($a, fn () => Organization::factory()->create());

        $this->context()->clear();
        $this->assertSame(0, DB::table('organizations')->count());
        $this->assertSame(0, DB::table('users')->count());
    }

    public function test_eloquent_fails_closed_without_a_tenant_context(): void
    {
        $this->expectException(MissingTenantContext::class);

        Organization::query()->count();
    }

    public function test_rls_rejects_writing_a_row_into_another_tenant(): void
    {
        [$a] = $this->makeTenant('tenant-a');
        [$b] = $this->makeTenant('tenant-b');

        $this->expectException(QueryException::class);
        $this->expectExceptionMessageMatches('/row-level security/');

        $this->inTenant($a, fn () => DB::table('organizations')->insert([
            'id' => (string) Str::uuid7(), 'tenant_id' => $b->id, 'code' => 'X', 'name' => 'X',
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    public function test_rls_prevents_updating_another_tenants_rows(): void
    {
        [$a] = $this->makeTenant('tenant-a');
        [$b] = $this->makeTenant('tenant-b');
        $orgB = $this->inTenant($b, fn () => Organization::factory()->create(['name' => 'Original']));

        $affected = $this->inTenant($a, fn () => DB::table('organizations')->where('id', $orgB->id)->update(['name' => 'Hacked']));

        $this->assertSame(0, $affected);
        $this->inTenant($b, fn () => $this->assertSame('Original', $orgB->fresh()->name));
    }

    public function test_tenant_id_cannot_be_changed_on_an_existing_row(): void
    {
        [$a] = $this->makeTenant('tenant-a');
        [$b] = $this->makeTenant('tenant-b');
        $org = $this->inTenant($a, fn () => Organization::factory()->create());

        $this->expectException(\LogicException::class);
        $this->inTenant($a, function () use ($org, $b) {
            $org->tenant_id = $b->id;
            $org->save();
        });
    }

    public function test_context_is_restored_after_run_as(): void
    {
        [$a] = $this->makeTenant('tenant-a');
        [$b] = $this->makeTenant('tenant-b');

        $this->context()->set($a);
        $this->context()->runAs($b, fn () => $this->assertSame($b->id, DB::selectOne("select current_setting('app.tenant_id') as t")->t));

        $this->assertSame($a->id, $this->context()->id());
        $this->assertSame($a->id, DB::selectOne("select current_setting('app.tenant_id') as t")->t);
    }
}
