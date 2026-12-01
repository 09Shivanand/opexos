<?php

namespace App\Modules\Process\Models;

use App\Modules\Identity\Models\User;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** History of standard times adopted for a process element, with provenance. Append-only. */
class StandardTimeVersion extends Model
{
    use BelongsToTenant, HasUuids;

    public const UPDATED_AT = null;

    public const CREATED_AT = 'published_at';

    protected $fillable = ['process_node_id', 'standard_time_ms', 'study_id', 'method', 'inputs', 'note', 'published_by'];

    protected function casts(): array
    {
        return ['inputs' => 'array', 'standard_time_ms' => 'integer', 'published_at' => 'datetime'];
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }
}
