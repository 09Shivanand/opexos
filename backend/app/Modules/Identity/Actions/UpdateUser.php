<?php

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Models\User;
use App\Support\Exceptions\DomainRuleViolation;
use Illuminate\Support\Facades\DB;

final class UpdateUser
{
    public function __construct(private readonly SyncUserRoles $roles) {}

    /** @param array<string, mixed> $data */
    public function handle(User $actor, User $user, array $data): User
    {
        return DB::transaction(function () use ($actor, $user, $data) {
            if (($data['status'] ?? null) === User::STATUS_INACTIVE && $actor->is($user)) {
                throw new DomainRuleViolation('You cannot deactivate your own account.', 'cannot_deactivate_self');
            }

            $user->fill($data)->save();

            if ($user->wasChanged('status') && $user->status === User::STATUS_INACTIVE) {
                $user->tokens()->delete(); // sign out everywhere immediately
                $this->roles->assertTenantKeepsAnAdmin($user->tenant_id);
            }
            if ($user->wasChanged('password')) {
                $user->tokens()->delete();
            }

            return $user->load('roles');
        });
    }
}
