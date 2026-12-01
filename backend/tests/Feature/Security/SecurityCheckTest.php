<?php

namespace Tests\Feature\Security;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * opexos:security-check is the deploy-time gate for what code cannot enforce on its own:
 * the database role, row-level security on every tenant table, the append-only triggers
 * and production settings. Each test breaks one thing and expects the gate to close.
 */
class SecurityCheckTest extends TestCase
{
    private function check(array $options = []): array
    {
        $code = Artisan::call('opexos:security-check', $options + ['--json' => true]);

        return [$code, json_decode(Artisan::output(), true)];
    }

    public function test_the_migrated_schema_passes(): void
    {
        [$code, $out] = $this->check();
        $this->assertSame(0, $code, json_encode($out));
        $this->assertTrue($out['ok']);
        $this->assertContains('isolation', array_column(array_filter($out['findings'], fn ($f) => $f['level'] === 'ok'), 'area'));
    }

    public function test_a_new_tenant_table_without_row_level_security_fails(): void
    {
        DB::statement('CREATE TABLE leaky_notes (id uuid primary key, tenant_id uuid not null, body text)');
        [$code, $out] = $this->check();
        $this->assertSame(1, $code);
        $this->assertStringContainsString('leaky_notes (RLS disabled)', json_encode($out));
    }

    public function test_a_permissive_policy_added_later_fails(): void
    {
        DB::statement('CREATE POLICY open_read ON studies USING (true)');
        [$code, $out] = $this->check();
        $this->assertSame(1, $code);
        $this->assertStringContainsString('studies.open_read (USING not tenant-bound)', json_encode($out));
    }

    public function test_a_disabled_append_only_trigger_fails(): void
    {
        DB::statement('ALTER TABLE audit_logs DISABLE TRIGGER audit_logs_no_update_delete');
        [$code, $out] = $this->check();
        $this->assertSame(1, $code);
        $this->assertStringContainsString('audit_logs.audit_logs_no_update_delete disabled', json_encode($out));
    }

    public function test_strict_mode_refuses_a_runtime_role_that_owns_the_schema_and_debug_mode(): void
    {
        config(['app.debug' => true]);
        [$code, $out] = $this->check(['--strict' => true]);
        $this->assertSame(1, $code);
        $failed = array_column(array_filter($out['findings'], fn ($f) => $f['level'] === 'fail'), 'message');
        // The test database is owned by the test role; production migrates as a separate owner.
        $this->assertNotEmpty(preg_grep('/owns \d+ tables/', $failed));
        $this->assertNotEmpty(preg_grep('/APP_DEBUG/', $failed));
    }

    public function test_token_lifetime_above_a_day_is_flagged(): void
    {
        config(['opexos.auth.max_token_ttl_minutes' => 60 * 24 * 30]);
        [, $out] = $this->check();
        $this->assertNotEmpty(preg_grep('/SANCTUM_MAX_TOKEN_TTL_MINUTES = 43200/', array_column($out['findings'], 'message')));
    }

    public function test_grant_refuses_the_owner_itself_and_bad_names(): void
    {
        $me = DB::selectOne('select current_user as u')->u;
        $this->assertSame(1, Artisan::call('opexos:grant-runtime-role', ['role' => $me]));
        $this->assertSame(1, Artisan::call('opexos:grant-runtime-role', ['role' => 'x; drop table users']));
        $this->assertSame(1, Artisan::call('opexos:grant-runtime-role', ['role' => 'no_such_role']));
        $this->assertSame(0, Artisan::call('opexos:grant-runtime-role', ['role' => '']));
    }
}
