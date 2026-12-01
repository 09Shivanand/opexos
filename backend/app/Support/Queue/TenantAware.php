<?php

namespace App\Support\Queue;

use App\Modules\Tenancy\Models\Tenant;
use App\Support\Exceptions\MissingTenantContext;
use App\Support\Tenancy\TenantContext;
use Closure;

/**
 * Job middleware: re-binds the tenant a job was dispatched for, so every query inside the job
 * runs under the application scope and PostgreSQL RLS. A job without a tenant fails closed.
 *
 * Jobs expose the tenant through a public `tenantId` property (use the CarriesTenant trait).
 */
final class TenantAware
{
    public function handle(object $job, Closure $next): mixed
    {
        $tenantId = $job->tenantId ?? null;
        if (! is_string($tenantId) || $tenantId === '') {
            throw new MissingTenantContext;
        }

        $context = app(TenantContext::class);
        $tenant = $context->runAsPlatform(fn () => Tenant::query()->find($tenantId));
        if ($tenant === null || ! $tenant->isActive()) {
            // Workspace removed or suspended after dispatch: drop the job silently.
            if (method_exists($job, 'delete')) {
                $job->delete();
            }

            return null;
        }

        return $context->runAs($tenant, fn () => $next($job));
    }
}
