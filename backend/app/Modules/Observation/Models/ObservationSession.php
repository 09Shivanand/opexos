<?php

namespace App\Modules\Observation\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Identity\Models\User;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ObservationSession extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const MODES = ['stopwatch', 'continuous', 'manual', 'sampling'];

    protected $fillable = ['study_id', 'observer_id', 'mode', 'device_label', 'client_uuid', 'started_at', 'ended_at', 'status', 'notes'];

    protected $attributes = ['status' => 'open'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    public function observer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'observer_id');
    }

    public function observations(): HasMany
    {
        return $this->hasMany(Observation::class, 'session_id');
    }
}
