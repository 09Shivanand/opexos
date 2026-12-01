<?php

namespace App\Modules\Improvement\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Engagement\Models\Study;
use App\Modules\Engagement\Models\StudyMember;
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
 * Human recommendations start "accepted"; AI suggestions start "proposed" and need a human
 * to accept them. Approval (recommendations.approve) cannot be given by whoever wrote or
 * accepted it.
 *
 * @property string $status
 * @property string $origin
 */
class Recommendation extends Model
{
    use Auditable, BelongsToTenant, HasUuids, PublishedForReaders, ScopesToOrganizations, SoftDeletes;

    public const STATUSES = ['proposed', 'accepted', 'rejected', 'approved', 'implemented'];

    public const PUBLISHED = ['approved', 'implemented'];

    protected $fillable = ['organization_id', 'finding_id', 'title', 'rationale', 'expected_impact', 'impact_value', 'impact_unit', 'impact_currency', 'effort', 'priority', 'risk', 'category_value_id', 'owner_id', 'status', 'origin', 'ai_interaction_id', 'confidence', 'assumptions', 'evidence_refs', 'created_by'];

    protected $attributes = ['origin' => 'human', 'priority' => 3, 'assumptions' => '[]', 'evidence_refs' => '[]'];

    protected function casts(): array
    {
        return ['assumptions' => 'array', 'evidence_refs' => 'array', 'impact_value' => 'float', 'priority' => 'integer', 'reviewed_at' => 'datetime', 'approved_at' => 'datetime'];
    }

    public function finding(): BelongsTo
    {
        return $this->belongsTo(Finding::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Configuration\Models\ClassificationValue::class, 'category_value_id');
    }

    public function actions(): HasMany
    {
        return $this->hasMany(Action::class)->orderBy('due_on')->orderBy('created_at');
    }

    public function scopeVisibleToUser(Builder $query, User $user): Builder
    {
        $query->visibleTo($user, 'recommendations.view');
        if (Study::membershipRestricted($user)) {
            $query->whereIn('finding_id', Finding::query()->whereIn('study_id', StudyMember::query()->where('user_id', $user->id)->select('study_id'))->select('id'));
        }
        return self::limitToPublished($query, $user, ['recommendations.manage', 'recommendations.approve'], self::PUBLISHED);
    }

    public function auditLabel(): string
    {
        return $this->title;
    }
}
