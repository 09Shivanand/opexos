<?php

namespace Database\Seeders\Demo;

use App\Modules\Identity\Models\User;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;

/**
 * Drives the real REST API in-process for demo seeding, so every demo record goes through
 * the same validation, policies, events and audit trail as a user's would. Each user gets a
 * short-lived token that is revoked when seeding ends.
 */
final class DemoApi
{
    /** @var array<string, string> */
    private array $tokens = [];

    private ?User $user = null;

    public function __construct(private readonly Tenant $tenant)
    {
        // Seeding is one fast burst; the per-user request budgets protect production traffic.
        RateLimiter::for('api', fn () => Limit::none());
        RateLimiter::for('capture', fn () => Limit::none());
    }

    public function as(User $user): self
    {
        $this->user = $user;

        return $this;
    }

    public function get(string $path, array $query = []): mixed
    {
        return $this->call('GET', $path.($query ? '?'.http_build_query($query) : ''));
    }

    public function post(string $path, array $body = [], int $expect = 0): mixed
    {
        return $this->call('POST', $path, $body, $expect);
    }

    public function put(string $path, array $body = []): mixed
    {
        return $this->call('PUT', $path, $body);
    }

    public function patch(string $path, array $body = []): mixed
    {
        return $this->call('PATCH', $path, $body);
    }

    public function revokeTokens(): void
    {
        app(TenantContext::class)->runAs($this->tenant, fn () => DB::table('personal_access_tokens')->where('name', 'demo-seed')->delete());
    }

    private function call(string $method, string $path, array $body = [], int $expect = 0): mixed
    {
        $user = $this->user ?? throw new RuntimeException('DemoApi: call as() first.');
        $token = $this->tokens[$user->id] ??= app(TenantContext::class)->runAs($this->tenant, fn () => $user->issueToken('demo-seed', now()->addHours(2))->plainTextToken);

        $request = Request::create('/api/v1/'.ltrim($path, '/'), $method, [], [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
            'HTTP_'.strtoupper(str_replace('-', '_', (string) config('opexos.tenancy.header', 'X-Tenant'))) => $this->tenant->slug,
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/json',
            'REMOTE_ADDR' => '127.0.0.1',
        ], $method === 'GET' ? null : json_encode($body));

        $kernel = app(Kernel::class);
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);
        app('auth')->forgetGuards();
        app(TenantContext::class)->clear();

        $status = $response->getStatusCode();
        $json = json_decode((string) $response->getContent(), true);
        if (($expect && $status !== $expect) || (! $expect && $status >= 300)) {
            throw new RuntimeException("Demo seed: {$method} {$path} returned {$status}: ".mb_strimwidth((string) $response->getContent(), 0, 800));
        }

        return $json['data'] ?? null;
    }
}
