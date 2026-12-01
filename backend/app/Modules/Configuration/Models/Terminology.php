<?php

namespace App\Modules\Configuration\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Terminology extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $table = 'terminology';

    /** Documented closed list of configurable nouns with English defaults. */
    public const DEFAULTS = [
        'org_unit' => ['Org unit', 'Org units'],
        'organization' => ['Organization', 'Organizations'],
        'project' => ['Project', 'Projects'],
        'study' => ['Study', 'Studies'],
        'observation' => ['Observation', 'Observations'],
        'process.process' => ['Process', 'Processes'],
        'process.sub_process' => ['Sub-process', 'Sub-processes'],
        'process.activity' => ['Activity', 'Activities'],
        'process.task' => ['Task', 'Tasks'],
        'process.step' => ['Step', 'Steps'],
        'element' => ['Element', 'Elements'],
        'finding' => ['Finding', 'Findings'],
        'recommendation' => ['Recommendation', 'Recommendations'],
        'action' => ['Action', 'Actions'],
        'operator' => ['Operator', 'Operators'],
        'batch' => ['Batch', 'Batches'],
        'shift' => ['Shift', 'Shifts'],
        'team' => ['Team', 'Teams'],
        'equipment' => ['Equipment', 'Equipment'],
        'cycle' => ['Cycle', 'Cycles'],
    ];

    protected $fillable = ['key', 'locale', 'singular', 'plural', 'template_key', 'is_customised'];

    protected function casts(): array
    {
        return ['is_customised' => 'boolean'];
    }

    public function auditLabel(): string
    {
        return $this->key;
    }
}
