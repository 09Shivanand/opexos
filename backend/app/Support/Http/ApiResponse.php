<?php

namespace App\Support\Http;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The single response envelope: { data, meta, message } (+ error for failures).
 * See docs/api/api-architecture.md.
 */
final class ApiResponse
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public static function ok(mixed $data = null, ?string $message = null, array $meta = [], int $status = 200): JsonResponse
    {
        if ($data instanceof JsonResource) {
            $data = $data->resolve(request());
        }

        return new JsonResponse([
            'data' => $data,
            'meta' => (object) $meta,
            'message' => $message,
        ], $status);
    }

    public static function created(mixed $data, ?string $message = null): JsonResponse
    {
        return self::ok($data, $message, [], 201);
    }

    public static function noContent(?string $message = null): JsonResponse
    {
        return self::ok(null, $message);
    }

    /**
     * @param  class-string<JsonResource>  $resource
     */
    public static function paginated(LengthAwarePaginator $page, string $resource, array $meta = []): JsonResponse
    {
        return self::ok(
            $resource::collection($page->getCollection())->resolve(request()),
            null,
            array_merge([
                'page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'last_page' => $page->lastPage(),
            ], $meta),
        );
    }

    /**
     * @param  array<string, mixed>|null  $details
     */
    public static function error(string $code, string $message, int $status, ?array $details = null): JsonResponse
    {
        return new JsonResponse([
            'data' => null,
            'message' => $message,
            'error' => [
                'code' => $code,
                'status' => $status,
                'details' => $details ? (object) $details : null,
                'request_id' => request()?->attributes->get('request_id'),
            ],
        ], $status);
    }
}
