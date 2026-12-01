<?php

namespace App\Modules\Operations\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Support\Authorization\ScopesToOrganizations;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property string $start_time HH:MM:SS local to time_zone
 * @property string $end_time HH:MM:SS local to time_zone
 * @property string $time_zone
 */
class Shift extends Model
{
    use Auditable, BelongsToTenant, HasUuids, ScopesToOrganizations, SoftDeletes;

    protected $fillable = ['organization_id', 'code', 'name', 'start_time', 'end_time', 'time_zone', 'active'];

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function crossesMidnight(): bool
    {
        return substr($this->end_time, 0, 5) < substr($this->start_time, 0, 5);
    }

    public function auditLabel(): string
    {
        return "{$this->code} — {$this->name}";
    }
}
