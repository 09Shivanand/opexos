<?php

namespace App\Modules\Observation\Models;

use App\Modules\Engagement\Models\Study;
use App\Modules\Engagement\Models\StudyElement;
use App\Modules\Identity\Models\User;
use App\Modules\Operations\Models\Batch;
use App\Modules\Operations\Models\Equipment;
use App\Modules\Operations\Models\Operator;
use App\Modules\Operations\Models\Shift;
use App\Modules\Process\Models\ProcessNode;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The fundamental data unit. Raw columns are immutable once submitted (database trigger);
 * corrections create a superseding row. Durations are integer milliseconds.
 *
 * Not Auditable via the generic trait: its lifecycle (capture, submit, correct, void) is
 * audited explicitly by the observation actions with domain-level events.
 *
 * @property string $id
 * @property string $status
 * @property int $duration_ms
 * @property string $data_quality
 */
class Observation extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = [
        'study_id', 'session_id', 'observer_id', 'process_node_id', 'study_element_id', 'operator_id', 'team_id', 'shift_id', 'batch_id',
        'equipment_id', 'location_id', 'process_map_step_id', 'case_ref', 'distance_m', 'material', 'sampling_slot_id', 'cycle_no', 'started_at', 'ended_at', 'duration_ms', 'performance_rating', 'quantity', 'reject_quantity', 'unit', 'notes', 'tags',
        'custom_fields', 'client_uuid', 'payload_hash', 'status', 'supersedes_id', 'correction_reason', 'captured_at', 'submitted_at',
        'data_quality', 'data_quality_reason',
    ];

    protected $attributes = ['status' => 'draft', 'data_quality' => 'ok', 'tags' => '[]', 'custom_fields' => '{}'];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime', 'ended_at' => 'datetime', 'captured_at' => 'datetime', 'submitted_at' => 'datetime',
            'duration_ms' => 'integer', 'performance_rating' => 'integer', 'cycle_no' => 'integer', 'quantity' => 'float', 'reject_quantity' => 'float', 'distance_m' => 'float',
            'tags' => 'array', 'custom_fields' => 'array',
        ];
    }

    public function study(): BelongsTo
    {
        return $this->belongsTo(Study::class);
    }

    public function observer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'observer_id');
    }

    public function processNode(): BelongsTo
    {
        return $this->belongsTo(ProcessNode::class);
    }

    public function studyElement(): BelongsTo
    {
        return $this->belongsTo(StudyElement::class);
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(Operator::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Operations\Models\Location::class);
    }

    public function processMapStep(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Process\Models\ProcessMapStep::class);
    }

    public function classifications(): HasMany
    {
        return $this->hasMany(ObservationClassification::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ObservationAttachment::class);
    }

    public function supersedes(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_id');
    }

    /** Data that analysis may use: submitted, current (not superseded/voided), not excluded. */
    public function scopeValid(Builder $query): Builder
    {
        return $query->where('status', 'submitted')->where('data_quality', '!=', 'excluded');
    }

    /** Stable key of what was observed (promoted study elements fold into their process node). */
    public function elementKey(?string $promotedNodeId = null): string
    {
        if ($this->process_map_step_id) {
            return 'step:'.$this->process_map_step_id;
        }
        if ($this->process_node_id) {
            return 'node:'.$this->process_node_id;
        }

        return $promotedNodeId ? 'node:'.$promotedNodeId : 'element:'.$this->study_element_id;
    }
}
