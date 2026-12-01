<?php

namespace App\Modules\Identity\Http\Middleware;

use App\Support\Exceptions\TenantAccessDenied;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureActiveUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user !== null && ! $user->isActive()) {
            $user->currentAccessToken()?->delete();
            throw new TenantAccessDenied('This account is inactive.', 'account_inactive');
        }

        return $next($request);
    }
}
