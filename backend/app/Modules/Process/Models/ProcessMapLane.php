<?php

namespace App\Modules\Process\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** A swimlane: the department, role, system or external party that performs steps. */
class ProcessMapLane extends Model
{
    use BelongsToTenant, HasUuids;

    public const KINDS = ['department', 'role', 'system', 'external', 'customer'];

    protected $fillable = ['process_map_id', 'name', 'kind', 'sort_order'];
}
