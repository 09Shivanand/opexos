<?php

namespace App\Modules\Process\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A typed step. "Timed" steps are observed in a Process Study: activities, decisions,
 * handoffs, waits, approvals, rework and loops. Start and end only frame the flow.
 */
class ProcessMapStep extends Model
{
    use BelongsToTenant, HasUuids;

    public const TYPES = ['start', 'end', 'activity', 'decision', 'handoff', 'wait', 'approval', 'rework', 'loop'];

    public const TIMED = ['activity', 'decision', 'handoff', 'wait', 'approval', 'rework', 'loop'];

    /** Steps that are waiting by nature: their whole duration is waiting time. */
    public const WAITING = ['wait'];

    protected $fillable = ['process_map_id', 'lane_id', 'type', 'code', 'name', 'description', 'process_node_id', 'value_class_value_id', 'planned_duration_s', 'sort_order', 'x', 'y'];

    protected function casts(): array
    {
        return ['planned_duration_s' => 'float', 'x' => 'float', 'y' => 'float'];
    }

    public function lane(): BelongsTo
    {
        return $this->belongsTo(ProcessMapLane::class, 'lane_id');
    }
}
