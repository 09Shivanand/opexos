<?php

namespace App\Modules\Tenancy\Http\Middleware;

use App\Modules\Identity\Models\PersonalAccessToken;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Exceptions\TenantAccessDenied;
use App\Support\Settings\WorkspaceSettings;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Binds the tenant *from the bearer token* before Sanctum loads the user, so the user lookup
 * itself runs under Row-Level Security. Client-supplied workspace claims are only compared,
 * never trusted. Unknown/invalid tokens fall through to auth:sanctum, which returns 401.
 */
final class BindTenantFromToken
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $plain = $request->bearerToken();
        $token = $plain ? PersonalAccessToken::findToken($plain) : null;

        if ($token === null) {
            return $next($request);
        }

        $requested = $request->attributes->get(ResolveRequestedTenant::ATTRIBUTE);

        if ($token->tenant_id === null) {
            if ($requested !== null) {
                throw new TenantAccessDenied('This token cannot be used for a workspace.', 'tenant_mismatch');
            }
            $this->context->setPlatform();

            return $next($request);
        }

        $tenant = Tenant::query()->find($token->tenant_id);
        if ($tenant === null) {
            return $next($request); // tenant removed: let auth fail with 401
        }

        if ($requested !== null && $requested !== $tenant->slug) {
            throw new TenantAccessDenied('This token belongs to a different workspace.', 'tenant_mismatch');
        }

        if (! $tenant->isActive()) {
            throw new TenantAccessDenied('This workspace is suspended.', 'tenant_suspended');
        }

        $this->context->set($tenant);

        // Workspace idle timeout: a token unused for too long is revoked (auth then fails with 401).
        $idle = app(WorkspaceSettings::class)->security($tenant)['idle_timeout_minutes'] ?? null;
        $lastSeen = $token->last_used_at ?? $token->created_at;
        if ($idle && $lastSeen && $lastSeen->lt(now()->subMinutes((int) $idle))) {
            $token->delete();
        }

        return $next($request);
    }
}
