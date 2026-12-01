<?php

namespace App\Modules\Improvement\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Configuration\Models\ClassificationValue;
use App\Modules\Engagement\Models\Project;
use App\Modules\Engagement\Models\Study;
use App\Modules\Engagement\Models\StudyMember;
use App\Modules\Identity\Models\User;
use App\Modules\Kpi\Models\KpiDefinition;
use App\Support\Authorization\ScopesToOrganizations;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An evidence-backed statement about the process. Draft → in review → approved / rejected →
 * closed. Cannot go to review without evidence; the author cannot approve it.
 *
 * @property string $id
 * @property string $status
 * @property string $origin
 * @property string|null $created_by
 */
class Finding extends Model
{
    use Auditable, BelongsToTenant, HasUuids, PublishedForReaders, ScopesToOrganizations, SoftDeletes;

    public const EDITABLE_STATUSES = ['draft', 'rejected'];

    /** What customer and executive viewers may see. */
    public const PUBLISHED = ['approved', 'closed'];

    protected $fillable = ['organization_id', 'project_id', 'study_id', 'title', 'description', 'category_value_id', 'severity_value_id', 'root_cause', 'kpi_impact', 'kpi_definition_id', 'owner_id', 'origin', 'ai_interaction_id', 'created_by', 'confidence', 'root_cause_status'];

    protected $attributes = ['status' => 'draft', 'origin' => 'human'];

    protected $hidden = ['search'];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'reviewed_at' => 'datetime'];
    }

    public function study(): BelongsTo
    {
        return $this->belongsTo(Study::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ClassificationValue::class, 'category_value_id');
    }

    public function severity(): BelongsTo
    {
        return $this->belongsTo(ClassificationValue::class, 'severity_value_id');
    }

    public function kpi(): BelongsTo
    {
        return $this->belongsTo(KpiDefinition::class, 'kpi_definition_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function evidence(): HasMany
    {
        return $this->hasMany(FindingEvidence::class)->orderBy('created_at');
    }

    public function opportunities(): HasMany
    {
        return $this->hasMany(Opportunity::class)->orderBy('created_at');
    }

    public function recommendations(): HasMany
    {
        return $this->hasMany(Recommendation::class)->orderBy('priority')->orderBy('created_at');
    }

    /** People who only read results see published findings only. */
    public static function seesDrafts(User $user, ?string $organizationId = null): bool
    {
        return $user->hasPermission('findings.manage', $organizationId) || $user->hasPermission('findings.approve', $organizationId);
    }

    public function scopeVisibleToUser(Builder $query, User $user): Builder
    {
        $query->visibleTo($user, 'findings.view');
        if (Study::membershipRestricted($user)) {
            $query->whereIn('study_id', StudyMember::query()->where('user_id', $user->id)->select('study_id'));
        }
        return self::limitToPublished($query, $user, ['findings.manage', 'findings.approve'], self::PUBLISHED);
    }

    public function auditLabel(): string
    {
        return $this->title;
    }
}
