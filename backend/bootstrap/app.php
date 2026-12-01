<?php

use App\Modules\Tenancy\Http\Middleware\ResolveRequestedTenant;
use App\Support\Exceptions\ApiExceptionRenderer;
use App\Support\Http\AssignRequestId;
use App\Support\Http\ForceJsonResponse;
use App\Support\Http\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        // Health probes: outside every middleware group (no session, no auth, no tenant).
        then: function () {
            Route::group([], base_path('routes/health.php'));
        },
    )
    ->withCommands([__DIR__.'/../app/Modules/Platform/Console', __DIR__.'/../app/Modules/Tenancy/Console', __DIR__.'/../app/Modules/Intelligence/Console'])
    ->withMiddleware(function (Middleware $middleware): void {
        // Global, so unmatched routes (404) and error responses carry the headers too.
        $middleware->prepend([AssignRequestId::class, SecurityHeaders::class, \App\Modules\System\Http\Middleware\RecordRequestMetrics::class]);
        $middleware->api(prepend: [ForceJsonResponse::class, ResolveRequestedTenant::class]);
        // The tenant must be bound from the token before authentication and route-model
        // binding run, so that both execute under the tenant scope and RLS.
        $middleware->prependToPriorityList(
            before: \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class,
            prepend: \App\Modules\Tenancy\Http\Middleware\BindTenantFromToken::class,
        );
        $middleware->trustProxies(at: env('TRUSTED_PROXIES', '127.0.0.1'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Expected refusals are answers, not errors: never sent to error tracking.
        $exceptions->dontReport([\App\Support\Exceptions\DomainRuleViolation::class, \App\Modules\Intelligence\Support\AiRejected::class]);
        $exceptions->report(function (Throwable $e) {
            app(\App\Support\Errors\ErrorTracker::class)->capture($e);
        });
        $exceptions->render(fn (Throwable $e, Request $request) => (new ApiExceptionRenderer)($e, $request));
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*', 'health', 'health/*') || $request->expectsJson());
    })->create();
