<?php

namespace App\Modules\Reporting\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $code
 * @property string $scope
 * @property list<array{type: string, options?: array<string, mixed>}> $sections
 */
class ReportTemplate extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $fillable = ['code', 'name', 'description', 'scope', 'sections', 'active', 'template_key', 'is_customised'];

    protected function casts(): array
    {
        return ['sections' => 'array', 'active' => 'boolean', 'is_customised' => 'boolean'];
    }

    public function auditLabel(): string
    {
        return $this->name;
    }
}
