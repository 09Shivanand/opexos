<?php

namespace App\Modules\Identity\Actions;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Models\PasswordResetToken;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Services\Notifier;
use App\Support\Exceptions\DomainRuleViolation;
use App\Support\Http\AppUrl;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Per-workspace password reset. request() behaves identically whether or not the account
 * exists, so it cannot be used to discover accounts.
 */
final class ResetPassword
{
    public function __construct(
        private readonly Notifier $notifier,
        private readonly AuditLogger $audit,
        private readonly TenantContext $context,
    ) {}

    public function request(string $email): void
    {
        $user = User::query()->whereRaw('lower(email) = ?', [mb_strtolower($email)])->first();
        if ($user === null || ! $user->isActive()) {
            return;
        }

        $token = Str::random(48);
        PasswordResetToken::query()->where('user_id', $user->id)->whereNull('used_at')->update(['used_at' => now()]);
        PasswordResetToken::create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addMinutes((int) config('opexos.auth.password_reset_ttl_minutes')),
        ]);
        $this->audit->record('auth.password_reset_requested', $user, actor: $user);

        $this->notifier->email(
            $user->email,
            $user->name,
            'Reset your password',
            ['Someone asked to reset the password for your account. If it was you, choose a new password below. The link works once and expires in '.config('opexos.auth.password_reset_ttl_minutes').' minutes.', 'If you did not ask for this, you can ignore this e-mail.'],
            'Choose a new password',
            AppUrl::to('/reset-password', $this->context->tenant(), ['token' => $token]),
        );
    }

    public function reset(string $token, string $password): User
    {
        return DB::transaction(function () use ($token, $password) {
            $row = PasswordResetToken::query()->where('token_hash', hash('sha256', $token))->lockForUpdate()->first();
            if ($row === null || $row->used_at !== null || $row->expires_at->isPast()) {
                throw new DomainRuleViolation('This reset link is invalid or has expired. Ask for a new one.', 'reset_token_invalid');
            }

            $user = User::query()->findOrFail($row->user_id);
            $user->password = $password;
            $user->password_changed_at = now();
            $user->save();
            $user->tokens()->delete();
            $row->update(['used_at' => now()]);
            $this->audit->record('auth.password_reset', $user, actor: $user);

            return $user;
        });
    }
}
