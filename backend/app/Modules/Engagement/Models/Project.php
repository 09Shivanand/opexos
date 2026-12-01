<?php

namespace App\Modules\Engagement\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Identity\Models\User;
use App\Modules\Organization\Models\Organization;
use App\Modules\Organization\Models\OrgUnit;
use App\Support\Authorization\ScopesToOrganizations;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property string $id
 * @property string $organization_id
 * @property string $status
 */
class Project extends Model
{
    use Auditable, BelongsToTenant, HasUuids, ScopesToOrganizations, SoftDeletes;

    public const STATUSES = ['draft', 'active', 'on_hold', 'completed', 'cancelled'];

    /** Allowed status transitions. */
    public const TRANSITIONS = [
        'draft' => ['active', 'cancelled'],
        'active' => ['on_hold', 'completed', 'cancelled'],
        'on_hold' => ['active', 'cancelled'],
        'completed' => ['active'],
        'cancelled' => [],
    ];

    protected $fillable = ['organization_id', 'code', 'name', 'objective', 'scope', 'primary_org_unit_id', 'manager_id', 'starts_on', 'ends_on', 'budget_amount', 'budget_currency'];

    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'budget_amount' => 'decimal:2'];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function primaryOrgUnit(): BelongsTo
    {
        return $this->belongsTo(OrgUnit::class, 'primary_org_unit_id');
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(ProjectMember::class);
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(ProjectMilestone::class)->orderBy('due_on')->orderBy('sort_order');
    }

    public function studies(): HasMany
    {
        return $this->hasMany(Study::class);
    }

    public function auditLabel(): string
    {
        return "{$this->code} — {$this->name}";
    }
}
