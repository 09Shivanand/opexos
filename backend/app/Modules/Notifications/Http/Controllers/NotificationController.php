<?php

namespace App\Modules\Notifications\Http\Controllers;

use App\Modules\Notifications\Models\UserNotification;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class NotificationController
{
    public function index(Request $request): JsonResponse
    {
        $query = UserNotification::query()->where('user_id', $request->user()->id);
        $unread = (clone $query)->whereNull('read_at')->count();
        $items = $query->orderByDesc('created_at')->limit(50)->get()->map(fn (UserNotification $n) => [
            'id' => $n->id,
            'type' => $n->type,
            'title' => $n->title,
            'body' => $n->body,
            'link' => $n->link,
            'read_at' => $n->read_at?->toIso8601String(),
            'created_at' => $n->created_at?->toIso8601String(),
        ]);

        return ApiResponse::ok($items, meta: ['unread' => $unread]);
    }

    public function read(Request $request, string $id): JsonResponse
    {
        $n = UserNotification::query()->where('user_id', $request->user()->id)->findOrFail($id);
        $n->update(['read_at' => $n->read_at ?? now()]);

        return ApiResponse::noContent();
    }

    public function readAll(Request $request): JsonResponse
    {
        UserNotification::query()->where('user_id', $request->user()->id)->whereNull('read_at')->update(['read_at' => now()]);

        return ApiResponse::noContent();
    }
}
