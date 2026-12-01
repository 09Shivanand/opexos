<?php

namespace App\Modules\Operations\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Configuration\Models\ClassificationValue;
use App\Support\Authorization\ScopesToOrganizations;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A person being observed. Not a user; never logs in. Identified by code in reports and AI
 * context; the display name is optional and may be hidden by workspace setting.
 */
class Operator extends Model
{
    use Auditable, BelongsToTenant, HasUuids, ScopesToOrganizations, SoftDeletes;

    protected $fillable = ['organization_id', 'team_id', 'code', 'display_name', 'skill_level_value_id', 'active', 'custom_fields'];

    protected $attributes = ['custom_fields' => '{}', 'active' => true];

    protected function casts(): array
    {
        return ['custom_fields' => 'array', 'active' => 'boolean'];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function skillLevel(): BelongsTo
    {
        return $this->belongsTo(ClassificationValue::class, 'skill_level_value_id');
    }

    /** Audit trails record the code only (data protection). */
    public function auditLabel(): string
    {
        return $this->code;
    }
}
