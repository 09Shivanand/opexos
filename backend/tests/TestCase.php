<?php

namespace Tests;

use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\User;
use App\Modules\Platform\Actions\ProvisionTenant;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected const PASSWORD = 'Password-123';

    protected function context(): TenantContext
    {
        return $this->app->make(TenantContext::class);
    }

    /**
     * Provision a workspace exactly as production does.
     *
     * @return array{0: Tenant, 1: User} [tenant, tenant admin]
     */
    protected function makeTenant(string $slug): array
    {
        $result = $this->app->make(ProvisionTenant::class)->handle(
            ['slug' => $slug, 'name' => Str::headline($slug)],
            ['name' => 'Admin '.$slug, 'email' => "admin@{$slug}.test", 'password' => self::PASSWORD],
        );

        return [$result['tenant'], $result['admin']];
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    protected function inTenant(Tenant $tenant, Closure $callback): mixed
    {
        return $this->context()->runAs($tenant, $callback);
    }

    /** Create a user in the tenant holding the given role (optionally scoped to one organization). */
    protected function makeUser(Tenant $tenant, string $roleKey, ?string $organizationId = null, array $attributes = []): User
    {
        return $this->inTenant($tenant, function () use ($tenant, $roleKey, $organizationId, $attributes) {
            $user = User::factory()->create($attributes);
            DB::table('user_roles')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $tenant->id,
                'user_id' => $user->id,
                'role_id' => Role::query()->where('key', $roleKey)->value('id'),
                'organization_id' => $organizationId,
                'created_at' => now(),
            ]);

            return $user;
        });
    }

    protected function makePlatformAdmin(): User
    {
        $this->context()->setPlatform();
        $user = new User(['name' => 'Platform', 'email' => 'root@opexos.test', 'password' => self::PASSWORD]);
        $user->is_platform_admin = true;
        $user->save();
        $this->context()->clear();

        return $user;
    }

    /**
     * Authenticate subsequent requests with a real bearer token for the user, and claim the
     * user's workspace via X-Tenant (unless $workspace overrides it).
     */
    protected function actingAsUser(User $user, ?string $workspace = null): static
    {
        $tenant = $user->tenant_id ? Tenant::query()->find($user->tenant_id) : null;
        $token = $tenant
            ? $this->inTenant($tenant, fn () => $user->issueToken('test', now()->addHour()))
            : $user->issueToken('test', now()->addHour());

        $this->app['auth']->forgetGuards();
        $this->defaultHeaders = [];

        $headers = ['Authorization' => 'Bearer '.$token->plainTextToken];
        $workspace ??= $tenant?->slug;
        if ($workspace !== null && $workspace !== '') {
            $headers['X-Tenant'] = $workspace;
        }

        return $this->withHeaders($headers);
    }

    protected function tearDown(): void
    {
        if ($this->app) {
            $this->context()->clear();
        }
        parent::tearDown();
    }
}
