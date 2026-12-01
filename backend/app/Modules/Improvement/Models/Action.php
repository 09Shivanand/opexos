<?php

namespace App\Modules\Improvement\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Identity\Models\User;
use App\Support\Authorization\ScopesToOrganizations;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Work that implements an approved recommendation. Overdue is derived (due date passed while
 * open or in progress), never stored.
 *
 * @property string $status
 * @property \Illuminate\Support\Carbon|null $due_on
 */
class Action extends Model
{
    use Auditable, BelongsToTenant, HasUuids, ScopesToOrganizations, SoftDeletes;

    public const STATUSES = ['open', 'assigned', 'in_progress', 'blocked', 'completed', 'validated', 'closed', 'cancelled'];

    /** Moves a person can make; validation (completed → validated) is its own step. */
    public const TRANSITIONS = [
        'open' => ['assigned', 'in_progress', 'blocked', 'completed', 'cancelled'],
        'assigned' => ['open', 'in_progress', 'blocked', 'completed', 'cancelled'],
        'in_progress' => ['assigned', 'blocked', 'completed', 'cancelled'],
        'blocked' => ['assigned', 'in_progress', 'cancelled'],
        'completed' => ['in_progress'],
        'validated' => ['closed'],
        'closed' => [],
        'cancelled' => ['open'],
    ];

    /** Still to be done: these can become overdue. */
    public const ACTIVE = ['open', 'assigned', 'in_progress', 'blocked'];

    /** Moves the owner may make with actions.update_own. */
    public const OWNER_MOVES = ['assigned', 'in_progress', 'blocked', 'completed'];

    protected $fillable = ['organization_id', 'recommendation_id', 'title', 'description', 'owner_id', 'owner_name', 'due_on', 'priority', 'created_by'];

    protected $attributes = ['status' => 'open', 'priority' => 3];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'completed_at' => 'datetime', 'verified_at' => 'datetime', 'closed_at' => 'datetime', 'priority' => 'integer'];
    }

    public function recommendation(): BelongsTo
    {
        return $this->belongsTo(Recommendation::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function benefits(): HasMany
    {
        return $this->hasMany(Benefit::class)->orderBy('created_at');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(ActionComment::class)->orderBy('created_at');
    }

    public function isOverdue(): bool
    {
        return $this->due_on !== null && in_array($this->status, self::ACTIVE, true) && $this->due_on->lt(today());
    }

    public function scopeOverdue(Builder $query): Builder
    {
        return $query->whereIn('status', self::ACTIVE)->whereNotNull('due_on')->where('due_on', '<', today()->toDateString());
    }

    public function scopeVisibleToUser(Builder $query, User $user): Builder
    {
        $scope = $user->organizationScope('actions.view');
        if ($scope === null) {
            return $query;
        }

        // Owners always see what is assigned to them, even outside their organization scope.
        return $query->where(fn ($q) => $q->whereIn($q->qualifyColumn('organization_id'), $scope)->orWhere($q->qualifyColumn('owner_id'), $user->id));
    }

    public function auditLabel(): string
    {
        return $this->title;
    }
}
