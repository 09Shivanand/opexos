<?php

namespace App\Modules\Audit\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Append-only audit record. The database rejects UPDATE/DELETE (trigger), and the model
 * refuses them too so mistakes surface early in development.
 */
class AuditLog extends Model
{
    use BelongsToTenant, HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = [
        'event', 'actor_id', 'actor_name', 'subject_type', 'subject_id', 'subject_label',
        'old_values', 'new_values', 'metadata', 'ip_address', 'user_agent', 'request_id',
    ];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function allowsPlatformRows(): bool
    {
        return true;
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Audit logs are append-only.'));
        static::deleting(fn () => throw new \LogicException('Audit logs are append-only.'));
    }
}
