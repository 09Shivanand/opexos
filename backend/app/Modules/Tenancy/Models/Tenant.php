<?php

namespace App\Modules\Tenancy\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A workspace. Global table (no tenant_id); only platform code writes it.
 *
 * @property string $id
 * @property string $slug
 * @property string $name
 * @property string $status
 * @property array<string, mixed> $branding
 * @property array<string, mixed> $settings
 */
class Tenant extends Model
{
    use HasUuids, SoftDeletes;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    /** Closed and waiting for the purge (tenant_deletions). */
    public const STATUS_PENDING_DELETION = 'pending_deletion';

    protected $fillable = [
        'slug', 'name', 'status', 'locale', 'timezone', 'currency', 'unit_system', 'date_format',
        'branding', 'settings', 'is_demo',
    ];

    protected $attributes = [
        'status' => self::STATUS_ACTIVE,
        'branding' => '{}',
        'settings' => '{}',
        'is_demo' => false,
    ];

    protected function casts(): array
    {
        return [
            'branding' => 'array',
            'settings' => 'array',
            'is_demo' => 'boolean',
        ];
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public static function findBySlug(string $slug): ?self
    {
        return static::query()->where('slug', strtolower($slug))->first();
    }
}
