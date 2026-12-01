<?php

namespace App\Modules\Tenancy\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** A ZIP of everything a workspace holds, for the customer to take away (data portability). */
class WorkspaceExport extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['requested_by', 'status'];

    protected $attributes = ['status' => 'queued'];

    protected function casts(): array
    {
        return ['row_counts' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime', 'expires_at' => 'datetime'];
    }
}
