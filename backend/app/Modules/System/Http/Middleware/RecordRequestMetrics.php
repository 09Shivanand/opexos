<?php

namespace App\Modules\System\Http\Middleware;

use App\Modules\System\Services\RequestMetrics;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Measures each request after the response has been sent (terminable middleware). */
final class RecordRequestMetrics
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set('metrics_started', microtime(true));

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! config('opexos.metrics.enabled') || $request->is('metrics')) {
            return;
        }
        $started = (float) ($request->attributes->get('metrics_started') ?? $request->server('REQUEST_TIME_FLOAT') ?? microtime(true));
        app(RequestMetrics::class)->record(RequestMetrics::group($request), $response->getStatusCode(), microtime(true) - $started);
    }
}
