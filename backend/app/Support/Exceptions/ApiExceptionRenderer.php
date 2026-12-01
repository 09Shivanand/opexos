<?php

namespace App\Support\Exceptions;

use App\Support\Http\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Throwable;

/**
 * Converts every exception on /api/* and /health* into the standard error envelope.
 * Internal details never leave the server unless APP_DEBUG is on.
 */
final class ApiExceptionRenderer
{
    public function __invoke(Throwable $e, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*', 'health', 'health/*')) {
            return null;
        }

        return match (true) {
            $e instanceof ValidationException => ApiResponse::error(
                $e->errorBag === 'credentials' ? 'invalid_credentials' : 'validation_failed',
                $e->errorBag === 'credentials' ? 'These credentials do not match our records.' : 'The given data was invalid.',
                422,
                $e->errors(),
            ),
            $e instanceof AuthenticationException => ApiResponse::error('unauthenticated', 'Authentication is required.', 401),
            $e instanceof TenantAccessDenied => ApiResponse::error($e->errorCode, $e->getMessage(), 403),
            $e instanceof AuthorizationException => ApiResponse::error('forbidden', 'You do not have permission to perform this action.', 403),
            $e instanceof ModelNotFoundException, $e instanceof NotFoundHttpException => ApiResponse::error('not_found', 'The requested resource was not found.', 404),
            $e instanceof MethodNotAllowedHttpException => ApiResponse::error('method_not_allowed', 'This method is not allowed for this endpoint.', 405),
            $e instanceof \App\Modules\Intelligence\Support\AiRejected => ApiResponse::error($e->errorCode, $e->getMessage(), $e->status, $e->interactionId ? ['ai_interaction_id' => $e->interactionId] : null),
            $e instanceof DomainRuleViolation => ApiResponse::error($e->errorCode, $e->getMessage(), 409),
            $e instanceof TooManyRequestsHttpException => $this->withHeaders(
                ApiResponse::error('too_many_requests', 'Too many requests. Please try again later.', 429), $e->getHeaders()
            ),
            $e instanceof HttpExceptionInterface => $this->withHeaders(ApiResponse::error(
                match ($e->getStatusCode()) { 400 => 'bad_request', 401 => 'unauthenticated', 403 => 'forbidden', 404 => 'not_found', 409 => 'conflict', 503 => 'service_unavailable', default => 'http_error' },
                $e->getMessage() !== '' && $e->getStatusCode() < 500 ? $e->getMessage() : 'The request could not be completed.',
                $e->getStatusCode(),
            ), $e->getHeaders()),
            default => $this->serverError($e),
        };
    }

    private function serverError(Throwable $e): JsonResponse
    {
        $details = config('app.debug') ? [
            'exception' => [get_class($e)],
            'message' => [$e instanceof QueryException ? 'Database error: '.$e->getMessage() : $e->getMessage()],
        ] : null;

        return ApiResponse::error('server_error', 'Something went wrong on our side. Please quote the request id if you contact support.', 500, $details);
    }

    /** @param array<string, string> $headers */
    private function withHeaders(JsonResponse $response, array $headers): JsonResponse
    {
        foreach ($headers as $name => $value) {
            $response->headers->set($name, $value);
        }

        return $response;
    }
}
