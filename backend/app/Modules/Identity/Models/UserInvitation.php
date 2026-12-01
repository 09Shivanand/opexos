<?php

namespace App\Modules\Identity\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $email
 * @property array<int, array{role_id: string, organization_id?: string|null}> $roles
 */
class UserInvitation extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $fillable = ['email', 'name', 'job_title', 'roles', 'token_hash', 'expires_at', 'accepted_at', 'revoked_at', 'invited_by', 'user_id'];

    protected array $auditExclude = ['token_hash'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['roles' => 'array', 'expires_at' => 'datetime', 'accepted_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function status(): string
    {
        return match (true) {
            $this->accepted_at !== null => 'accepted',
            $this->revoked_at !== null => 'revoked',
            $this->expires_at->isPast() => 'expired',
            default => 'pending',
        };
    }

    public function auditLabel(): string
    {
        return $this->email;
    }
}
