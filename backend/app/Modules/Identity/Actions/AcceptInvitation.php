<?php

namespace App\Modules\Identity\Actions;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserInvitation;
use App\Support\Exceptions\DomainRuleViolation;
use Illuminate\Support\Facades\DB;

final class AcceptInvitation
{
    public function __construct(
        private readonly SyncUserRoles $roles,
        private readonly AuditLogger $audit,
    ) {}

    public static function findOpen(string $token): UserInvitation
    {
        $invitation = UserInvitation::query()->where('token_hash', hash('sha256', $token))->first();
        if ($invitation === null || $invitation->status() !== 'pending') {
            throw new DomainRuleViolation('This invitation link is invalid, expired or has already been used.', 'invitation_invalid');
        }

        return $invitation;
    }

    public function handle(string $token, string $name, string $password): User
    {
        return DB::transaction(function () use ($token, $name, $password) {
            $invitation = self::findOpen($token);
            UserInvitation::query()->lockForUpdate()->find($invitation->id);

            if (User::query()->whereRaw('lower(email) = ?', [$invitation->email])->exists()) {
                throw new DomainRuleViolation('An account with this email already exists. Sign in instead.', 'user_exists');
            }

            $user = User::create([
                'name' => $name,
                'email' => $invitation->email,
                'password' => $password,
                'job_title' => $invitation->job_title,
            ]);
            $user->forceFill(['password_changed_at' => now()])->saveQuietly();

            if ($invitation->roles) {
                $this->roles->handle($user, $invitation->roles);
            }

            $invitation->update(['accepted_at' => now(), 'user_id' => $user->id]);
            $this->audit->record('user.invitation_accepted', $user, metadata: ['invitation_id' => $invitation->id], actor: $user);

            return $user->load('roles');
        });
    }
}
