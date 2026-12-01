<?php

namespace App\Support\Http;

use App\Modules\Tenancy\Models\Tenant;

/** Links into the web app for e-mails and notifications. */
final class AppUrl
{
    /** @param array<string, string> $query */
    public static function to(string $path, ?Tenant $tenant, array $query = []): string
    {
        $base = rtrim(str_replace('{workspace}', $tenant?->slug ?? 'app', (string) config('opexos.app_url')), '/');
        // When workspaces are not on their own subdomain the SPA needs the slug in the URL.
        if ($tenant && ! str_contains((string) config('opexos.app_url'), '{workspace}')) {
            $query = ['workspace' => $tenant->slug, ...$query];
        }

        return $base.'/'.ltrim($path, '/').($query ? '?'.http_build_query($query) : '');
    }
}
