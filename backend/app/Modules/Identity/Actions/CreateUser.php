<?php

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\DB;

final class CreateUser
{
    public function __construct(private readonly SyncUserRoles $syncRoles) {}

    /**
     * @param  array{name: string, email: string, password: string, job_title?: string|null, status?: string, locale?: string|null, timezone?: string|null}  $data
     * @param  list<array{role_id: string, organization_id?: string|null}>  $roles
     */
    public function handle(array $data, array $roles = []): User
    {
        return DB::transaction(function () use ($data, $roles) {
            $user = User::create($data);
            if ($roles !== []) {
                $this->syncRoles->handle($user, $roles);
            }

            return $user->load('roles');
        });
    }
}
