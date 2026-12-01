<?php

namespace App\Modules\Operations\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Configuration\Models\ClassificationValue;
use App\Modules\Organization\Models\OrgUnit;
use App\Support\Authorization\ScopesToOrganizations;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Equipment extends Model
{
    use Auditable, BelongsToTenant, HasUuids, ScopesToOrganizations, SoftDeletes;

    protected $table = 'equipment';

    protected $fillable = ['organization_id', 'org_unit_id', 'code', 'name', 'type_value_id', 'manufacturer', 'model', 'serial_number', 'active', 'custom_fields'];

    protected $attributes = ['custom_fields' => '{}', 'active' => true];

    protected function casts(): array
    {
        return ['custom_fields' => 'array', 'active' => 'boolean'];
    }

    public function orgUnit(): BelongsTo
    {
        return $this->belongsTo(OrgUnit::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(ClassificationValue::class, 'type_value_id');
    }

    public function auditLabel(): string
    {
        return "{$this->code} — {$this->name}";
    }
}
