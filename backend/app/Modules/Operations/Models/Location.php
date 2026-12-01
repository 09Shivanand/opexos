<?php

namespace App\Modules\Operations\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Organization\Models\OrgUnit;
use App\Support\Authorization\ScopesToOrganizations;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Where work is observed: a workstation, room, zone, line or storage area (optionally nested). */
class Location extends Model
{
    use Auditable, BelongsToTenant, HasUuids, ScopesToOrganizations, SoftDeletes;

    public const KINDS = ['workstation', 'area', 'room', 'zone', 'line', 'storage', 'office', 'outdoor', 'other'];

    protected $fillable = ['organization_id', 'org_unit_id', 'parent_id', 'code', 'name', 'kind', 'description', 'active'];

    protected $attributes = ['kind' => 'workstation', 'active' => true];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function orgUnit(): BelongsTo
    {
        return $this->belongsTo(OrgUnit::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function auditLabel(): string
    {
        return "{$this->code} — {$this->name}";
    }
}
