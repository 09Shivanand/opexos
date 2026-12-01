<?php

namespace App\Modules\Process\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ProcessMapFlow extends Model
{
    use BelongsToTenant, HasUuids;

    public const KINDS = ['normal', 'rework', 'loop', 'exception'];

    protected $fillable = ['process_map_id', 'from_step_id', 'to_step_id', 'label', 'kind'];
}
