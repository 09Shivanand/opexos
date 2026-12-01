<?php

namespace App\Modules\Methodology\Http\Controllers;

use App\Modules\Methodology\Methodology;
use App\Modules\Methodology\MethodologyRegistry;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;

final class MethodologyController
{
    public function index(): JsonResponse
    {
        return ApiResponse::ok(array_values(array_map(fn (Methodology $m) => $m->toArray(), MethodologyRegistry::all())));
    }

    public function show(string $key): JsonResponse
    {
        $m = MethodologyRegistry::find($key);
        abort_unless($m !== null, 404);

        return ApiResponse::ok($m->toArray());
    }
}
