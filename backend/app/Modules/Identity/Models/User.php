<?php

namespace App\Modules\Identity\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Identity\Services\PermissionResolver;
use App\Support\Tenancy\BelongsToTenant;
use Database\Factories\UserFactory;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\NewAccessToken;

/**
 * @property string $id
 * @property string|null $tenant_id
 * @property string $name
 * @property string $email
 * @property string $status
 * @property bool $is_platform_admin
 */
class User extends Authenticatable
{
    use Auditable, BelongsToTenant, HasApiTokens, HasFactory, HasUuids, Notifiable, SoftDeletes;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_INACTIVE = 'inactive';

    protected $fillable = ['name', 'email', 'password', 'job_title', 'status', 'locale', 'timezone'];

    protected $hidden = ['password', 'remember_token'];

    /** Never written to the audit log. */
    protected array $auditExclude = ['password', 'remember_token', 'last_login_at', 'known_devices', 'password_changed_at'];

    protected $attributes = [
        'status' => self::STATUS_ACTIVE,
        'is_platform_admin' => false,
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_platform_admin' => 'boolean',
            'last_login_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'known_devices' => 'array',
        ];
    }

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }

    /** Platform administrators have no tenant (see TenantScope). */
    public function allowsPlatformRows(): bool
    {
        return true;
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles')->withPivot(['id', 'organization_id', 'tenant_id']);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /**
     * True when the user holds the permission - for a specific organization when given,
     * otherwise for at least one scope (callers then filter by organizationScope()).
     */
    public function hasPermission(string $permission, ?string $organizationId = null): bool
    {
        return app(PermissionResolver::class)->allows($this, $permission, $organizationId);
    }

    /**
     * @return list<string>|null null = unrestricted; list = only these organization ids
     */
    public function organizationScope(string $permission): ?array
    {
        return app(PermissionResolver::class)->organizationScope($this, $permission);
    }

    /** Tenant-bound token with an explicit expiry. */
    public function issueToken(string $name, DateTimeInterface $expiresAt, ?string $ip = null, ?string $userAgent = null): NewAccessToken
    {
        $plain = sprintf('%s%s%s', config('sanctum.token_prefix', ''), $tokenEntropy = \Illuminate\Support\Str::random(40), hash('crc32b', $tokenEntropy));

        $token = $this->tokens()->create([
            'name' => $name,
            'token' => hash('sha256', $plain),
            'abilities' => ['*'],
            'expires_at' => $expiresAt,
            'tenant_id' => $this->tenant_id,
            'ip_address' => $ip,
            'user_agent' => $userAgent ? \Illuminate\Support\Str::limit($userAgent, 500, '') : null,
            'device_hash' => $userAgent ? self::deviceHash($this->id, $userAgent) : null,
        ]);

        return new NewAccessToken($token, $token->getKey().'|'.$plain);
    }

    public static function deviceHash(string $userId, string $userAgent): string
    {
        return hash('sha256', $userId.'|'.$userAgent);
    }

    /** Remember a device; returns true when it had not been seen before. */
    public function rememberDevice(string $hash): bool
    {
        $known = $this->known_devices ?? [];
        if (in_array($hash, $known, true)) {
            return false;
        }
        $this->known_devices = array_slice([$hash, ...$known], 0, 20);
        $this->saveQuietly();

        return true;
    }

    public function auditLabel(): string
    {
        return $this->name.' <'.$this->email.'>';
    }
}
