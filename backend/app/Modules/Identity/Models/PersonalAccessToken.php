<?php

namespace App\Modules\Identity\Models;

use Laravel\Sanctum\PersonalAccessToken as SanctumToken;

/**
 * Sanctum token permanently bound to the tenant of its owner.
 *
 * @property string|null $tenant_id
 */
class PersonalAccessToken extends SanctumToken
{
    protected $table = 'personal_access_tokens';

    protected $fillable = ['name', 'token', 'abilities', 'expires_at', 'tenant_id', 'ip_address', 'user_agent', 'device_hash'];
}
