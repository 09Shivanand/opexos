<?php

namespace Tests\Feature\Account;

use App\Modules\Identity\Models\PersonalAccessToken;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserInvitation;
use App\Modules\Notifications\Mail\WorkspaceMail;
use App\Modules\Organization\Models\Organization;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AccountLifecycleTest extends TestCase
{
    private function tokenFromMail(string $path): string
    {
        $url = null;
        Mail::assertQueued(WorkspaceMail::class, function (WorkspaceMail $m) use (&$url, $path) {
            if ($m->actionUrl && str_contains($m->actionUrl, $path)) {
                $url = $m->actionUrl;
            }

            return true;
        });
        parse_str((string) parse_url((string) $url, PHP_URL_QUERY), $q);

        return $q['token'];
    }

    public function test_admin_invites_and_the_person_sets_their_own_password(): void
    {
        Mail::fake();
        [$tenant, $admin] = $this->makeTenant('acme');
        $org = $this->inTenant($tenant, fn () => Organization::factory()->create());
        $viewer = $this->inTenant($tenant, fn () => Role::query()->where('key', 'customer_viewer')->value('id'));

        $this->actingAsUser($admin)->postJson('/api/v1/invitations', [
            'email' => 'New.Person@Client.test', 'name' => 'New Person',
            'roles' => [['role_id' => $viewer, 'organization_id' => $org->id]],
        ])->assertCreated()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.email', 'new.person@client.test');

        $token = $this->tokenFromMail('/accept-invitation');
        $this->defaultHeaders = [];

        $this->withHeaders(['X-Tenant' => 'acme'])->getJson("/api/v1/auth/invitations/{$token}")
            ->assertOk()->assertJsonPath('data.email', 'new.person@client.test')->assertJsonPath('data.workspace.slug', 'acme');

        $accepted = $this->withHeaders(['X-Tenant' => 'acme'])->postJson('/api/v1/auth/invitations/accept', [
            'token' => $token, 'name' => 'New Person', 'password' => 'Brand-New-Pass-1', 'password_confirmation' => 'Brand-New-Pass-1',
        ]);
        $accepted->assertOk()->assertJsonPath('data.user.email', 'new.person@client.test');
        $this->assertSame([$org->id], $accepted->json('data.permission_scopes')['organizations.view']);

        // Single use
        $this->withHeaders(['X-Tenant' => 'acme'])->postJson('/api/v1/auth/invitations/accept', [
            'token' => $token, 'name' => 'Again', 'password' => 'Brand-New-Pass-1', 'password_confirmation' => 'Brand-New-Pass-1',
        ])->assertStatus(409)->assertJsonPath('error.code', 'invitation_invalid');

        // The token is useless in another workspace
        $this->makeTenant('globex');
        $this->withHeaders(['X-Tenant' => 'globex'])->getJson("/api/v1/auth/invitations/{$token}")->assertStatus(409);
    }

    public function test_expired_and_revoked_invitations_cannot_be_used(): void
    {
        Mail::fake();
        [$tenant, $admin] = $this->makeTenant('acme');
        $id = $this->actingAsUser($admin)->postJson('/api/v1/invitations', ['email' => 'late@acme.test'])->json('data.id');
        $token = $this->tokenFromMail('/accept-invitation');

        $this->inTenant($tenant, fn () => UserInvitation::query()->whereKey($id)->update(['expires_at' => now()->subMinute()]));
        $this->defaultHeaders = [];
        $this->withHeaders(['X-Tenant' => 'acme'])->getJson("/api/v1/auth/invitations/{$token}")->assertStatus(409);

        $this->actingAsUser($admin)->postJson("/api/v1/invitations/{$id}/resend")->assertOk()->assertJsonPath('data.status', 'pending');
        $this->actingAsUser($admin)->deleteJson("/api/v1/invitations/{$id}")->assertOk();
        $this->actingAsUser($admin)->getJson('/api/v1/invitations')->assertJsonPath('data.0.status', 'revoked');
    }

    public function test_invitations_respect_allowed_email_domains_and_existing_users(): void
    {
        Mail::fake();
        [, $admin] = $this->makeTenant('acme');
        $this->actingAsUser($admin)->patchJson('/api/v1/workspace/settings/security', ['allowed_email_domains' => ['Acme.test']])->assertOk();

        $this->postJson('/api/v1/invitations', ['email' => 'x@gmail.test'])->assertStatus(409)->assertJsonPath('error.code', 'email_domain_not_allowed');
        $this->postJson('/api/v1/invitations', ['email' => 'admin@acme.test'])->assertStatus(409)->assertJsonPath('error.code', 'user_exists');
        $this->postJson('/api/v1/invitations', ['email' => 'ok@acme.test'])->assertCreated();
    }

    public function test_password_reset_never_reveals_whether_an_account_exists(): void
    {
        Mail::fake();
        [, $admin] = $this->makeTenant('acme');

        $a = $this->withHeaders(['X-Tenant' => 'acme'])->postJson('/api/v1/auth/password/forgot', ['email' => 'admin@acme.test'])->assertOk()->json('message');
        $b = $this->withHeaders(['X-Tenant' => 'acme'])->postJson('/api/v1/auth/password/forgot', ['email' => 'nobody@acme.test'])->assertOk()->json('message');
        $c = $this->withHeaders(['X-Tenant' => 'no-such'])->postJson('/api/v1/auth/password/forgot', ['email' => 'admin@acme.test'])->assertOk()->json('message');
        $this->assertSame($a, $b);
        $this->assertSame($a, $c);
        Mail::assertQueuedCount(1);

        $old = $admin->issueToken('laptop', now()->addHour());
        $token = $this->tokenFromMail('/reset-password');
        $this->withHeaders(['X-Tenant' => 'acme'])->postJson('/api/v1/auth/password/reset', [
            'token' => $token, 'password' => 'Fresh-Password-9', 'password_confirmation' => 'Fresh-Password-9',
        ])->assertOk();

        $this->assertNull(PersonalAccessToken::findToken($old->plainTextToken), 'existing sessions are revoked');
        $this->withHeaders(['X-Tenant' => 'acme'])->postJson('/api/v1/auth/login', ['email' => 'admin@acme.test', 'password' => 'Fresh-Password-9'])->assertOk();
        $this->withHeaders(['X-Tenant' => 'acme'])->postJson('/api/v1/auth/password/reset', [
            'token' => $token, 'password' => 'Other-Password-9', 'password_confirmation' => 'Other-Password-9',
        ])->assertStatus(409)->assertJsonPath('error.code', 'reset_token_invalid');
    }

    public function test_users_change_their_password_and_manage_sessions(): void
    {
        [$tenant, $admin] = $this->makeTenant('acme');
        $other = $this->inTenant($tenant, fn () => $admin->issueToken('tablet', now()->addHour()));

        $this->actingAsUser($admin);
        $sessions = $this->getJson('/api/v1/auth/sessions')->assertOk()->json('data');
        $this->assertCount(2, $sessions);
        $this->assertCount(1, array_filter($sessions, fn ($s) => $s['current']));

        $this->putJson('/api/v1/auth/password', ['current_password' => 'wrong', 'password' => 'Another-Pass-77', 'password_confirmation' => 'Another-Pass-77'])
            ->assertStatus(422)->assertJsonValidationErrors(['current_password'], 'error.details');
        $this->putJson('/api/v1/auth/password', ['current_password' => self::PASSWORD, 'password' => 'Another-Pass-77', 'password_confirmation' => 'Another-Pass-77'])->assertOk();

        $this->assertNull(PersonalAccessToken::findToken($other->plainTextToken), 'other sessions signed out');
        $this->getJson('/api/v1/auth/sessions')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_a_user_can_revoke_one_session_but_not_someone_elses(): void
    {
        [$tenant, $admin] = $this->makeTenant('acme');
        $consultant = $this->makeUser($tenant, 'consultant');
        $theirs = $this->inTenant($tenant, fn () => $consultant->issueToken('phone', now()->addHour()));
        $mine = $this->inTenant($tenant, fn () => $admin->issueToken('phone', now()->addHour()));

        $this->actingAsUser($admin)->deleteJson('/api/v1/auth/sessions/'.$theirs->accessToken->id)->assertNotFound();
        $this->deleteJson('/api/v1/auth/sessions/'.$mine->accessToken->id)->assertOk();
        $this->assertNull(PersonalAccessToken::findToken($mine->plainTextToken));
        $this->assertNotNull(PersonalAccessToken::findToken($theirs->plainTextToken));
    }

    public function test_workspace_security_settings_apply(): void
    {
        [$tenant, $admin] = $this->makeTenant('acme');
        $this->actingAsUser($admin);

        $this->patchJson('/api/v1/workspace/settings/security', ['password_min_length' => 8])->assertStatus(422);
        $this->patchJson('/api/v1/workspace/settings/security', ['token_ttl_minutes' => 99999])->assertStatus(422);
        $this->patchJson('/api/v1/workspace/settings/security', ['password_min_length' => 16, 'token_ttl_minutes' => 60, 'idle_timeout_minutes' => 30])->assertOk();

        $this->postJson('/api/v1/users', ['name' => 'Short', 'email' => 's@acme.test', 'password' => 'Twelve-Chars1'])  // gitleaks:allow (deliberately weak test password)
            ->assertStatus(422)->assertJsonValidationErrors(['password'], 'error.details');

        $this->defaultHeaders = [];
        $login = $this->withHeaders(['X-Tenant' => 'acme'])->postJson('/api/v1/auth/login', ['email' => 'admin@acme.test', 'password' => self::PASSWORD])->assertOk();
        $this->assertEqualsWithDelta(now()->addMinutes(60)->timestamp, strtotime($login->json('data.expires_at')), 5);

        // Idle timeout
        PersonalAccessToken::query()->update(['last_used_at' => now()->subMinutes(31)]);
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => 'Bearer '.$login->json('data.token')])->getJson('/api/v1/auth/me')->assertStatus(401);
    }

    public function test_new_device_login_alert_when_enabled(): void
    {
        Mail::fake();
        [, $admin] = $this->makeTenant('acme');
        $this->actingAsUser($admin)->patchJson('/api/v1/workspace/settings/security', ['notify_new_device_login' => true])->assertOk();
        $this->defaultHeaders = [];
        $login = fn (string $ua) => $this->withHeaders(['X-Tenant' => 'acme', 'User-Agent' => $ua])
            ->postJson('/api/v1/auth/login', ['email' => 'admin@acme.test', 'password' => self::PASSWORD])->assertOk();

        $login('Laptop/1.0');
        $login('Laptop/1.0');
        Mail::assertNothingQueued();
        $login('Phone/2.0');
        Mail::assertQueued(WorkspaceMail::class, fn ($m) => str_contains($m->subjectLine, 'New sign-in'));
    }

    public function test_non_admins_cannot_change_security_or_invite(): void
    {
        [$tenant] = $this->makeTenant('acme');
        $consultant = $this->makeUser($tenant, 'consultant');

        $this->actingAsUser($consultant)->patchJson('/api/v1/workspace/settings/security', ['token_ttl_minutes' => 60])->assertForbidden();
        $this->postJson('/api/v1/invitations', ['email' => 'x@acme.test'])->assertForbidden();
        $this->getJson('/api/v1/workspace/settings')->assertOk()->assertJsonPath('data.security.password_min_length', 12);
    }

    public function test_in_app_notifications(): void
    {
        [$tenant, $admin] = $this->makeTenant('acme');
        $this->inTenant($tenant, fn () => app(\App\Modules\Notifications\Services\Notifier::class)->notify($admin, 'test', 'Hello there', null, '/projects', false));

        $this->actingAsUser($admin)->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('meta.unread', 1)->assertJsonPath('data.0.title', 'Hello there');
        $this->postJson('/api/v1/notifications/read-all')->assertOk();
        $this->getJson('/api/v1/notifications')->assertJsonPath('meta.unread', 0);
    }
}
