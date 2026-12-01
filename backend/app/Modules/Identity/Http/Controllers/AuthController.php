<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Actions\AuthenticateUser;
use App\Modules\Identity\Http\Requests\LoginRequest;
use App\Modules\Identity\Http\Resources\UserResource;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\PermissionResolver;
use App\Modules\Tenancy\Http\Middleware\ResolveRequestedTenant;
use App\Modules\Tenancy\Http\Resources\TenantResource;
use App\Support\Http\ApiResponse;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AuthController
{
    public function login(LoginRequest $request, AuthenticateUser $authenticate): JsonResponse
    {
        $result = $authenticate->handle(
            $request->attributes->get(ResolveRequestedTenant::ATTRIBUTE),
            $request->string('email')->toString(),
            $request->string('password')->toString(),
            $request->string('device_name')->toString() ?: 'web',
            $request->ip(),
            $request->userAgent(),
        );

        return ApiResponse::ok([
            'token' => $result['token']->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $result['token']->accessToken->expires_at?->toIso8601String(),
            ...$this->session($result['user'], $result['tenant']),
        ]);
    }

    public function me(Request $request, TenantContext $context): JsonResponse
    {
        return ApiResponse::ok($this->session($request->user(), $context->tenant()));
    }

    public function logout(Request $request, AuditLogger $audit): JsonResponse
    {
        $user = $request->user();
        $user->currentAccessToken()->delete();
        $audit->record('auth.logout', $user);

        return ApiResponse::noContent('Signed out.');
    }

    public function logoutAll(Request $request, AuditLogger $audit): JsonResponse
    {
        $user = $request->user();
        $count = $user->tokens()->delete();
        $audit->record('auth.logout_all', $user, metadata: ['revoked_tokens' => $count]);

        return ApiResponse::noContent('Signed out on all devices.');
    }

    /** @return array<string, mixed> */
    public static function sessionPayload(User $user, $tenant): array
    {
        return (new self)->session($user, $tenant);
    }

    /** @return array<string, mixed> */
    private function session(User $user, $tenant): array
    {
        // Platform administrators hold no workspace roles.
        $user->tenant_id === null ? $user->setRelation('roles', $user->newCollection()) : $user->loadMissing('roles');
        $permissions = app(PermissionResolver::class)->for($user);

        return [
            'user' => (new UserResource($user))->resolve(request()),
            'tenant' => $tenant ? (new TenantResource($tenant))->resolve(request()) : null,
            'permissions' => array_keys($permissions),
            // null = all organizations; list = restricted
            'permission_scopes' => (object) $permissions,
        ];
    }
}
