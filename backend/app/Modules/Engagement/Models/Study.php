<?php

namespace App\Modules\Engagement\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Configuration\Models\ClassificationValue;
use App\Modules\Identity\Models\User;
use App\Modules\Operations\Models\Batch;
use App\Modules\Organization\Models\OrgUnit;
use App\Modules\Process\Models\ProcessNode;
use App\Support\Authorization\ScopesToOrganizations;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A study run by one methodology from the registry (time, motion, time-and-motion,
 * work sampling, process study). The methodology is engine behaviour; the study type is
 * configuration from the industry template (e.g. "Changeover study").
 *
 * @property string $id
 * @property string $project_id
 * @property string $organization_id
 * @property string $method
 * @property string $status
 * @property array<string, mixed> $settings
 */
class Study extends Model
{
    use Auditable, BelongsToTenant, HasUuids, ScopesToOrganizations, SoftDeletes;

    /** Live methodology keys (see config/methodologies.php and MethodologyRegistry). */
    public const METHODS = ['time', 'motion', 'time_motion', 'work_sampling', 'process', 'smed', 'line_balancing', 'oee'];

    public const STATUSES = ['draft', 'planned', 'scheduled', 'in_progress', 'data_collection_complete', 'analysis', 'review', 'report_generation', 'completed', 'archived', 'cancelled'];

    public const TRANSITIONS = [
        'draft' => ['planned', 'cancelled'],
        'planned' => ['draft', 'scheduled', 'in_progress', 'cancelled'],
        'scheduled' => ['planned', 'in_progress', 'cancelled'],
        'in_progress' => ['data_collection_complete', 'cancelled'],
        'data_collection_complete' => ['analysis', 'in_progress'],
        'analysis' => ['review', 'in_progress'],
        'review' => ['report_generation', 'analysis'],
        'report_generation' => ['completed', 'review'],
        'completed' => ['archived', 'review'],
        'archived' => ['completed'],
        'cancelled' => [],
    ];

    /** Observations may be captured while the study is being prepared or running. */
    public const CAPTURE_OPEN = ['planned', 'scheduled', 'in_progress'];

    /** Customers and executives see results from review onwards. */
    public const RESULTS_PUBLISHED = ['review', 'report_generation', 'completed', 'archived'];

    /** Nothing about the study may change any more. */
    public const CLOSED = ['completed', 'archived', 'cancelled'];

    /** Team roles on a study. */
    public const ROLES = ['project_manager', 'lead', 'industrial_engineer', 'observer', 'analyst', 'sme', 'customer_representative', 'reviewer', 'approver'];

    protected $fillable = ['project_id', 'code', 'name', 'method', 'study_type_value_id', 'org_unit_id', 'process_node_id', 'objective', 'scope', 'methodology', 'planned_observation_count', 'starts_on', 'ends_on', 'settings', 'custom_fields'];

    protected $attributes = ['status' => 'draft', 'settings' => '{}', 'custom_fields' => '{}'];

    protected function casts(): array
    {
        return ['settings' => 'array', 'custom_fields' => 'array', 'starts_on' => 'date', 'ends_on' => 'date', 'completed_at' => 'datetime', 'archived_at' => 'datetime', 'planned_observation_count' => 'integer'];
    }

    protected static function booted(): void
    {
        // Keep the denormalised organization in step with the project.
        static::saving(function (self $study) {
            if ($study->isDirty('project_id') || ! $study->organization_id) {
                $study->organization_id = Project::query()->whereKey($study->project_id)->value('organization_id');
            }
        });
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function orgUnit(): BelongsTo
    {
        return $this->belongsTo(OrgUnit::class);
    }

    public function processNode(): BelongsTo
    {
        return $this->belongsTo(ProcessNode::class);
    }

    public function studyType(): BelongsTo
    {
        return $this->belongsTo(ClassificationValue::class, 'study_type_value_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(StudyMember::class);
    }

    public function batches(): BelongsToMany
    {
        return $this->belongsToMany(Batch::class, 'study_batches')->withPivot('tenant_id');
    }

    public function elements(): HasMany
    {
        return $this->hasMany(StudyElement::class)->orderBy('sort_order')->orderBy('name');
    }

    public function observations(): HasMany
    {
        return $this->hasMany(\App\Modules\Observation\Models\Observation::class);
    }

    /** Valid data only: submitted, not superseded, not voided. */
    public function validObservations(): HasMany
    {
        return $this->observations()->where('status', 'submitted');
    }

    public function isMember(User $user, ?string $role = null): bool
    {
        return $this->members()->where('user_id', $user->id)->when($role, fn ($q) => $q->where('role', $role))->exists();
    }

    public function isOpenForCapture(): bool
    {
        return in_array($this->status, self::CAPTURE_OPEN, true);
    }

    /** Studies the user may see: organization scope, and membership for field roles. */
    public function scopeVisibleToUser(Builder $query, User $user): Builder
    {
        $query->visibleTo($user, 'studies.view');

        if (self::membershipRestricted($user)) {
            $query->whereIn('id', StudyMember::query()->where('user_id', $user->id)->select('study_id'));
        }

        return $query;
    }

    /** Observers and SMEs (who capture or review but do not manage) only see assigned studies. */
    public static function membershipRestricted(User $user): bool
    {
        return ! $user->hasPermission('studies.manage')
            && ($user->hasPermission('studies.observe') || $user->hasPermission('studies.review'));
    }

    /** Viewers see analysis and results only once a study is under review or complete. */
    public function resultsVisibleTo(User $user): bool
    {
        if ($user->hasPermission('studies.manage') || $user->hasPermission('studies.review') || $user->hasPermission('studies.observe')) {
            return true;
        }

        return in_array($this->status, self::RESULTS_PUBLISHED, true);
    }

    public function methodology(): \App\Modules\Methodology\Methodology
    {
        return \App\Modules\Methodology\MethodologyRegistry::get($this->method);
    }

    public function auditLabel(): string
    {
        return "{$this->code} — {$this->name}";
    }
}
