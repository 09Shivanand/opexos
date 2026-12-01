<?php

namespace App\Modules\Identity\Actions;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Services\Notifier;
use App\Support\Settings\WorkspaceSettings;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Exceptions\TenantAccessDenied;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\NewAccessToken;

/**
 * Verifies credentials inside one workspace (or the platform space when no workspace is
 * given) and issues a tenant-bound token. Every failure path returns the same error so the
 * endpoint cannot be used to discover which workspaces or accounts exist.
 */
final class AuthenticateUser
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditLogger $audit,
        private readonly WorkspaceSettings $settings,
        private readonly Notifier $notifier,
    ) {}

    /**
     * @return array{user: User, tenant: Tenant|null, token: NewAccessToken}
     */
    public function handle(?string $workspace, string $email, string $password, string $deviceName, ?string $ip = null, ?string $userAgent = null): array
    {
        $tenant = null;

        if ($workspace !== null) {
            $tenant = Tenant::findBySlug($workspace) ?? $this->fail();
            if (! $tenant->isActive()) {
                throw new TenantAccessDenied('This workspace is suspended.', 'tenant_suspended');
            }
            $this->context->set($tenant);
        } else {
            $this->context->setPlatform();
        }

        /** @var User|null $user */
        $user = User::query()
            ->whereRaw('lower(email) = ?', [mb_strtolower($email)])
            ->when($tenant === null, fn ($q) => $q->where('is_platform_admin', true))
            ->first();

        // Equalise timing: verify against a real bcrypt hash even when the user does not exist.
        $valid = Hash::check($password, $user?->password ?? '$2y$12$FVODboj9GVgB3m6QxjMh7uWXY25kal8qopGnW1CsQjYuTkKDhayKm');

        if ($user === null || ! $valid) {
            if ($user !== null) {
                $this->audit->record('auth.login_failed', $user, metadata: ['reason' => 'invalid_password'], actor: $user);
            }
            $this->fail();
        }

        if (! $user->isActive()) {
            $this->audit->record('auth.login_failed', $user, metadata: ['reason' => 'inactive'], actor: $user);
            throw new TenantAccessDenied('This account is inactive.', 'account_inactive');
        }

        $user->forceFill(['last_login_at' => now()])->saveQuietly();

        $token = $user->issueToken($deviceName, now()->addMinutes($this->settings->tokenTtlMinutes($tenant)), $ip, $userAgent);
        $this->audit->record('auth.login', $user, metadata: ['device' => $deviceName], actor: $user);

        if ($tenant !== null && $userAgent !== null) {
            $hadDevices = ! empty($user->known_devices);
            $isNew = $user->rememberDevice(User::deviceHash($user->id, $userAgent));
            if ($isNew && $hadDevices && $this->settings->security($tenant)['notify_new_device_login']) {
                $this->notifier->notify(
                    $user, 'security.new_device', 'New sign-in to your account',
                    "Your account was used to sign in from a new device ({$deviceName}, IP {$ip}). If this wasn't you, change your password and sign out of all sessions.",
                    '/account/security',
                );
            }
        }

        return ['user' => $user, 'tenant' => $tenant, 'token' => $token];
    }

    private function fail(): never
    {
        throw ValidationException::withMessages(['email' => ['These credentials do not match our records.']])
            ->errorBag('credentials');
    }
}
