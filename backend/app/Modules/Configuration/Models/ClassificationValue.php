<?php

namespace App\Modules\Configuration\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $scheme_id
 * @property string $code
 * @property string $label
 * @property string|null $semantic
 * @property array<string, mixed> $meta
 */
class ClassificationValue extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    /** Closed vocabulary the engines understand (mirrors the DB CHECK constraint). */
    public const SEMANTICS = [
        'value_added', 'business_value_added', 'non_value_added',
        'work', 'waiting', 'walking', 'searching', 'transport', 'handling', 'inspection', 'setup', 'cleaning',
        'delay', 'idle', 'rework', 'documentation', 'communication', 'other',
        'low', 'medium', 'high', 'critical',
    ];

    protected $fillable = ['scheme_id', 'code', 'label', 'description', 'semantic', 'color', 'icon', 'meta', 'sort_order', 'active', 'template_key', 'is_customised'];

    protected $attributes = ['meta' => '{}'];

    protected function casts(): array
    {
        return ['meta' => 'array', 'active' => 'boolean', 'is_customised' => 'boolean', 'sort_order' => 'integer'];
    }

    public function scheme(): BelongsTo
    {
        return $this->belongsTo(ClassificationScheme::class, 'scheme_id');
    }

    public function auditLabel(): string
    {
        return $this->label;
    }
}
