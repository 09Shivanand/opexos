<?php

namespace App\Modules\Process\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A process map: swimlanes, typed steps and flows. Owned by a study (Process Study) or kept
 * at customer level as a reusable map. The same model will carry VSM and process mining.
 */
class ProcessMap extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $fillable = ['organization_id', 'study_id', 'process_node_id', 'name', 'description', 'version', 'status', 'created_by'];

    protected $attributes = ['status' => 'draft', 'version' => 1];

    protected function casts(): array
    {
        return ['version' => 'integer'];
    }

    public function lanes(): HasMany
    {
        return $this->hasMany(ProcessMapLane::class)->orderBy('sort_order');
    }

    public function steps(): HasMany
    {
        return $this->hasMany(ProcessMapStep::class)->orderBy('sort_order');
    }

    public function flows(): HasMany
    {
        return $this->hasMany(ProcessMapFlow::class);
    }

    public function auditLabel(): string
    {
        return $this->name;
    }
}
