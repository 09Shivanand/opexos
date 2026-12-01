<?php

namespace Tests\Feature\Auth;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Models\PersonalAccessToken;
use App\Modules\Tenancy\Models\Tenant;
use Tests\TestCase;

class LoginTest extends TestCase
{
    private function login(?string $workspace, string $email, string $password = self::PASSWORD)
    {
        return $this->withHeaders($workspace ? ['X-Tenant' => $workspace] : [])
            ->postJson('/api/v1/auth/login', ['email' => $email, 'password' => $password, 'device_name' => 'phpunit']);
    }

    public function test_user_logs_in_to_their_workspace_and_receives_a_tenant_bound_token(): void
    {
        [$tenant, $admin] = $this->makeTenant('acme');

        $response = $this->login('acme', 'ADMIN@acme.test')->assertOk();

        $response->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.email', 'admin@acme.test')
            ->assertJsonPath('data.tenant.slug', 'acme')
            ->assertJsonPath('message', null);
        $this->assertContains('org_units.manage', $response->json('data.permissions'));
        $this->assertNull($response->json('data.permission_scopes')['org_units.manage']);
        $this->assertStringStartsWith('opx_', explode('|', $response->json('data.token'))[1]);

        $token = PersonalAccessToken::findToken($response->json('data.token'));
        $this->assertSame($tenant->id, $token->tenant_id);
        $this->assertNotNull($token->expires_at);

        $this->inTenant($tenant, fn () => $this->assertTrue(AuditLog::query()->where('event', 'auth.login')->where('actor_id', $admin->id)->exists()));
    }

    public function test_the_workspace_can_be_resolved_from_the_subdomain(): void
    {
        $this->makeTenant('acme');

        $this->postJson('http://acme.opexos.test/api/v1/auth/login', ['email' => 'admin@acme.test', 'password' => self::PASSWORD])
            ->assertOk()->assertJsonPath('data.tenant.slug', 'acme');
    }

    public function test_wrong_password_unknown_user_and_unknown_workspace_fail_identically(): void
    {
        [$tenant, $admin] = $this->makeTenant('acme');

        $a = $this->login('acme', 'admin@acme.test', 'Wrong-Password-1')->assertStatus(422)->json();
        $b = $this->login('acme', 'nobody@acme.test')->assertStatus(422)->json();
        $c = $this->login('no-such-workspace', 'admin@acme.test')->assertStatus(422)->json();

        foreach ([$a, $b, $c] as $body) {
            $this->assertSame('invalid_credentials', $body['error']['code']);
            $this->assertSame('These credentials do not match our records.', $body['message']);
        }

        $this->inTenant($tenant, fn () => $this->assertSame(1, AuditLog::query()->where('event', 'auth.login_failed')->where('subject_id', $admin->id)->count()));
    }

    public function test_a_user_cannot_log_in_to_another_workspace(): void
    {
        $this->makeTenant('acme');
        $this->makeTenant('globex');

        $this->login('globex', 'admin@acme.test')->assertStatus(422);
    }

    public function test_same_email_can_exist_in_two_workspaces_independently(): void
    {
        [$a] = $this->makeTenant('acme');
        [$b] = $this->makeTenant('globex');
        $this->makeUser($a, 'consultant', null, ['email' => 'sam@shared.test', 'password' => 'Acme-Password-1']);
        $this->makeUser($b, 'consultant', null, ['email' => 'sam@shared.test', 'password' => 'Globex-Password-1']);

        $this->login('acme', 'sam@shared.test', 'Acme-Password-1')->assertOk()->assertJsonPath('data.tenant.slug', 'acme');
        $this->login('globex', 'sam@shared.test', 'Globex-Password-1')->assertOk()->assertJsonPath('data.tenant.slug', 'globex');
        $this->login('globex', 'sam@shared.test', 'Acme-Password-1')->assertStatus(422);
    }

    public function test_inactive_users_cannot_log_in(): void
    {
        [$tenant] = $this->makeTenant('acme');
        $this->makeUser($tenant, 'consultant', null, ['email' => 'gone@acme.test', 'status' => 'inactive']);

        $this->login('acme', 'gone@acme.test')->assertStatus(403)->assertJsonPath('error.code', 'account_inactive');
    }

    public function test_suspended_workspaces_reject_login_and_existing_tokens(): void
    {
        [$tenant, $admin] = $this->makeTenant('acme');
        $this->actingAsUser($admin);
        $tenant->update(['status' => Tenant::STATUS_SUSPENDED]);

        $this->getJson('/api/v1/auth/me')->assertStatus(403)->assertJsonPath('error.code', 'tenant_suspended');

        $this->defaultHeaders = [];
        $this->login('acme', 'admin@acme.test')->assertStatus(403)->assertJsonPath('error.code', 'tenant_suspended');
    }

    public function test_platform_admins_log_in_without_a_workspace_and_tenant_users_cannot(): void
    {
        $this->makePlatformAdmin();
        $this->makeTenant('acme');

        $this->login(null, 'root@opexos.test')->assertOk()->assertJsonPath('data.tenant', null)->assertJsonPath('data.permissions', []);
        $this->login(null, 'admin@acme.test')->assertStatus(422);
        $this->login('acme', 'root@opexos.test')->assertStatus(422);
    }

    public function test_expired_tokens_are_rejected(): void
    {
        [, $admin] = $this->makeTenant('acme');
        $this->actingAsUser($admin);
        PersonalAccessToken::query()->update(['expires_at' => now()->subMinute()]);

        $this->getJson('/api/v1/auth/me')->assertStatus(401)->assertJsonPath('error.code', 'unauthenticated');
    }

    public function test_logout_revokes_the_token(): void
    {
        [, $admin] = $this->makeTenant('acme');
        $this->actingAsUser($admin)->postJson('/api/v1/auth/logout')->assertOk();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/auth/me')->assertStatus(401);
    }

    public function test_logout_all_revokes_every_token(): void
    {
        [$tenant, $admin] = $this->makeTenant('acme');
        $admin->issueToken('other-device', now()->addHour());

        $this->actingAsUser($admin)->postJson('/api/v1/auth/logout-all')->assertOk();
        $this->assertSame(0, PersonalAccessToken::query()->where('tokenable_id', $admin->id)->count());
    }

    public function test_login_is_throttled(): void
    {
        $this->makeTenant('acme');

        for ($i = 0; $i < 5; $i++) {
            $this->login('acme', 'admin@acme.test', 'Wrong-Password-1')->assertStatus(422);
        }
        $this->login('acme', 'admin@acme.test')->assertStatus(429)->assertJsonPath('error.code', 'too_many_requests')->assertHeader('Retry-After');
    }

    public function test_me_returns_the_session(): void
    {
        [, $admin] = $this->makeTenant('acme');

        $this->actingAsUser($admin)->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.id', $admin->id)
            ->assertJsonPath('data.tenant.slug', 'acme')
            ->assertJsonPath('data.user.roles.0.key', 'tenant_admin')
            ->assertHeader('X-Request-Id');
    }
}
