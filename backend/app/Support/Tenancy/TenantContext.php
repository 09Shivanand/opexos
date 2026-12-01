<?php

namespace App\Support\Tenancy;

use App\Modules\Tenancy\Models\Tenant;
use App\Support\Exceptions\MissingTenantContext;
use Closure;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\QueryException;

/**
 * Holds the tenant for the current request / job and mirrors it into the PostgreSQL
 * session so Row-Level Security applies. Registered as a scoped singleton: it is reset
 * between requests and between queued jobs.
 *
 * States:
 *  - tenant      a tenant is bound; queries are limited to it (app scope + RLS)
 *  - platform    a platform administrator; only platform rows (tenant_id IS NULL) are visible
 *  - none        nothing bound; tenant queries fail closed
 *  - bypass      inside runAsPlatform(): tenant filtering disabled for trusted platform code
 */
final class TenantContext
{
    private ?Tenant $tenant = null;

    private bool $platform = false;

    private int $bypassDepth = 0;

    /** Last state written to the DB session; null = never written by this process. */
    private ?string $syncedState = null;

    public function __construct(private readonly ConnectionInterface $db) {}

    public function set(Tenant $tenant): void
    {
        $this->tenant = $tenant;
        $this->platform = false;
        $this->sync();
    }

    public function setPlatform(): void
    {
        $this->tenant = null;
        $this->platform = true;
        $this->sync();
    }

    public function clear(): void
    {
        $this->tenant = null;
        $this->platform = false;
        $this->bypassDepth = 0;
        $this->restore();
    }

    /** Forget what was written to the DB session (call after the connection is replaced). */
    public function forgetSyncedState(): void
    {
        $this->syncedState = null;
    }

    public function tenant(): ?Tenant
    {
        return $this->tenant;
    }

    public function id(): ?string
    {
        return $this->tenant?->getKey();
    }

    public function hasTenant(): bool
    {
        return $this->tenant !== null;
    }

    public function isPlatform(): bool
    {
        return $this->platform;
    }

    public function isBypassing(): bool
    {
        return $this->bypassDepth > 0;
    }

    /** @throws MissingTenantContext */
    public function requireId(): string
    {
        return $this->id() ?? throw new MissingTenantContext;
    }

    /**
     * Run a callback as the given tenant, restoring the previous state afterwards.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function runAs(Tenant $tenant, Closure $callback): mixed
    {
        [$prevTenant, $prevPlatform, $prevBypass] = [$this->tenant, $this->platform, $this->bypassDepth];
        $this->tenant = $tenant;
        $this->platform = false;
        $this->bypassDepth = 0;
        $this->sync();

        try {
            return $callback();
        } finally {
            [$this->tenant, $this->platform, $this->bypassDepth] = [$prevTenant, $prevPlatform, $prevBypass];
            $this->restore();
        }
    }

    /**
     * Wrap a callback that runs later in this request — a streamed download, for example —
     * so it runs as the tenant bound now, whatever the context is when it is invoked.
     */
    public function carry(Closure $callback): Closure
    {
        $tenant = $this->tenant ?? throw new MissingTenantContext;

        return fn (...$args) => $this->runAs($tenant, fn () => $callback(...$args));
    }

    /**
     * Run trusted platform code with tenant filtering disabled (application scope and RLS).
     * Use only for provisioning, authentication lookups, migrations and seeders.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function runAsPlatform(Closure $callback): mixed
    {
        $this->bypassDepth++;
        $this->sync();

        try {
            return $callback();
        } finally {
            $this->bypassDepth--;
            $this->restore();
        }
    }

    /**
     * Restore after a callback. If the callback failed inside a database transaction, the
     * transaction is aborted and cannot accept the reset; it will be rolled back, which
     * reverts the session settings too. We then mark the DB state as unknown so the next
     * sync rewrites it - and never mask the original exception.
     */
    private function restore(): void
    {
        try {
            $this->sync();
        } catch (QueryException) {
            $this->syncedState = null;
        }
    }

    /** Push the current state into the database session (PostgreSQL only). */
    private function sync(): void
    {
        if ($this->db->getDriverName() !== 'pgsql') {
            return;
        }

        $values = [$this->id() ?? '', $this->platform ? 'on' : 'off', $this->bypassDepth > 0 ? 'on' : 'off'];
        $state = implode('|', $values);

        // Skip redundant round-trips. A null synced state means "unknown" (e.g. a reused
        // worker connection), so the first sync always writes - including a clear().
        if ($state === $this->syncedState) {
            return;
        }

        $this->db->select(
            "select set_config('app.tenant_id', ?, false), set_config('app.platform_scope', ?, false), set_config('app.bypass_tenant', ?, false)",
            $values,
        );
        $this->syncedState = $state;
    }
}
