<?php

namespace App\Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tenant business routes. Platform administrators are deliberately excluded: they manage
 * workspaces, they do not browse customer data.
 */
final class EnsureTenantUser
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if($request->user()?->tenant_id === null, 403, 'Platform administrators cannot access workspace data.');

        return $next($request);
    }
}
