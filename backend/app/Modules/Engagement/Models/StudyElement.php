<?php

namespace App\Modules\Engagement\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Process\Models\ProcessNode;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A one-off element discovered in the field; can later be promoted into the process map. */
class StudyElement extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $fillable = ['study_id', 'name', 'process_node_id', 'promoted_node_id', 'sort_order', 'created_by'];

    public function processNode(): BelongsTo
    {
        return $this->belongsTo(ProcessNode::class);
    }

    public function auditLabel(): string
    {
        return $this->name;
    }
}
