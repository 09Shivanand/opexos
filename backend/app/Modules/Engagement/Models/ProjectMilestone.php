<?php

namespace App\Modules\Engagement\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ProjectMilestone extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $fillable = ['project_id', 'name', 'due_on', 'completed_at', 'sort_order'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'completed_at' => 'datetime'];
    }

    public function auditLabel(): string
    {
        return $this->name;
    }
}
