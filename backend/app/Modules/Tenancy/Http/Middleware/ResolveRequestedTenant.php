<?php

namespace App\Modules\Tenancy\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Determines which workspace the client *asks* for (X-Tenant header, else subdomain of the
 * configured base domain). The value is only a claim: it selects the workspace at login and
 * is cross-checked against the token afterwards. It never grants access by itself.
 */
final class ResolveRequestedTenant
{
    public const ATTRIBUTE = 'requested_tenant_slug';

    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set(self::ATTRIBUTE, self::slugFrom($request));

        return $next($request);
    }

    public static function slugFrom(Request $request): ?string
    {
        $header = trim((string) $request->headers->get(config('opexos.tenancy.header'), ''));
        if ($header !== '') {
            return strtolower($header);
        }

        $base = strtolower(trim((string) config('opexos.tenancy.base_domain'), '.'));
        $host = strtolower($request->getHost());
        if ($base === '' || ! str_ends_with($host, '.'.$base)) {
            return null;
        }

        $sub = substr($host, 0, -strlen('.'.$base));
        if ($sub === '' || str_contains($sub, '.') || in_array($sub, config('opexos.tenancy.reserved_slugs'), true)) {
            return null;
        }

        return $sub;
    }
}
