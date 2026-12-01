<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Actions\AcceptInvitation;
use App\Modules\Identity\Actions\ResetPassword;
use App\Modules\Identity\Http\Requests\StoreUserRequest;
use App\Modules\Identity\Models\PersonalAccessToken;
use App\Modules\Tenancy\Http\Middleware\ResolveRequestedTenant;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Exceptions\DomainRuleViolation;
use App\Support\Http\ApiResponse;
use App\Support\Settings\WorkspaceSettings;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Self-service account endpoints: invitation acceptance, password reset (public, per workspace)
 * and password change / session management (authenticated).
 */
final class AccountController
{
    public function __construct(private readonly TenantContext $context) {}

    public function showInvitation(Request $request, string $token): JsonResponse
    {
        $tenant = $this->bindWorkspace($request, 'invitation_invalid');
        $invitation = AcceptInvitation::findOpen($token);

        return ApiResponse::ok([
            'email' => $invitation->email,
            'name' => $invitation->name,
            'workspace' => ['name' => $tenant->name, 'slug' => $tenant->slug],
            'expires_at' => $invitation->expires_at->toIso8601String(),
        ]);
    }

    public function acceptInvitation(Request $request, AcceptInvitation $accept, WorkspaceSettings $settings): JsonResponse
    {
        $tenant = $this->bindWorkspace($request, 'invitation_invalid');
        $data = $request->validate([
            'token' => ['required', 'string', 'max:100'],
            'name' => ['required', 'string', 'max:160'],
            'password' => ['required', 'string', 'max:200', 'confirmed', StoreUserRequest::passwordRule()],
        ]);

        $user = $accept->handle($data['token'], $data['name'], $data['password']);
        $token = $user->issueToken('web', now()->addMinutes($settings->tokenTtlMinutes($tenant)), $request->ip(), $request->userAgent());
        if ($request->userAgent()) {
            $user->rememberDevice($user::deviceHash($user->id, $request->userAgent()));
        }

        return ApiResponse::ok([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
            ...AuthController::sessionPayload($user, $tenant),
        ], 'Welcome to '.$tenant->name.'.');
    }

    public function forgotPassword(Request $request, ResetPassword $reset): JsonResponse
    {
        $request->validate(['email' => ['required', 'email:rfc', 'max:254']]);
        $slug = $request->attributes->get(ResolveRequestedTenant::ATTRIBUTE);
        $tenant = $slug ? Tenant::findBySlug($slug) : null;

        if ($tenant !== null && $tenant->isActive()) {
            $this->context->set($tenant);
            $reset->request($request->string('email')->toString());
        }

        // Identical response whether or not the workspace or account exists.
        return ApiResponse::noContent('If an account exists for that address, we have sent a link to reset the password.');
    }

    public function resetPassword(Request $request, ResetPassword $reset): JsonResponse
    {
        $this->bindWorkspace($request, 'reset_token_invalid');
        $data = $request->validate([
            'token' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', 'max:200', 'confirmed', StoreUserRequest::passwordRule()],
        ]);
        $reset->reset($data['token'], $data['password']);

        return ApiResponse::noContent('Your password has been changed. Sign in with the new password.');
    }

    public function changePassword(Request $request, AuditLogger $audit): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'max:200', 'confirmed', 'different:current_password', StoreUserRequest::passwordRule()],
        ]);
        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => ['The current password is not correct.']]);
        }

        $user->password = $data['password'];
        $user->password_changed_at = now();
        $user->save();
        // Sign out every other session; keep this one.
        $user->tokens()->where('id', '!=', $user->currentAccessToken()->id)->delete();
        $audit->record('auth.password_changed', $user);

        return ApiResponse::noContent('Password changed. Your other sessions were signed out.');
    }

    public function sessions(Request $request): JsonResponse
    {
        $current = $request->user()->currentAccessToken()->id;
        $sessions = PersonalAccessToken::query()
            ->where('tokenable_type', 'user')->where('tokenable_id', $request->user()->id)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->orderByDesc('last_used_at')->orderByDesc('created_at')->get()
            ->map(fn (PersonalAccessToken $t) => [
                'id' => (string) $t->id,
                'device_name' => $t->name,
                'ip_address' => $t->ip_address,
                'user_agent' => $t->user_agent,
                'created_at' => $t->created_at?->toIso8601String(),
                'last_used_at' => $t->last_used_at?->toIso8601String(),
                'expires_at' => $t->expires_at?->toIso8601String(),
                'current' => $t->id === $current,
            ]);

        return ApiResponse::ok($sessions);
    }

    public function revokeSession(Request $request, AuditLogger $audit, string $id): JsonResponse
    {
        $token = PersonalAccessToken::query()
            ->where('tokenable_type', 'user')->where('tokenable_id', $request->user()->id)
            ->findOrFail($id);
        $token->delete();
        $audit->record('auth.session_revoked', $request->user(), metadata: ['device' => $token->name]);

        return ApiResponse::noContent('Session signed out.');
    }

    private function bindWorkspace(Request $request, string $failureCode): Tenant
    {
        $slug = $request->attributes->get(ResolveRequestedTenant::ATTRIBUTE);
        $tenant = $slug ? Tenant::findBySlug($slug) : null;
        if ($tenant === null || ! $tenant->isActive()) {
            throw new DomainRuleViolation('This link is invalid or has expired.', $failureCode);
        }
        $this->context->set($tenant);

        return $tenant;
    }
}
