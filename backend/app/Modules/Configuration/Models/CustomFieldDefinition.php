<?php

namespace App\Modules\Configuration\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $entity
 * @property string $key
 * @property string $label
 * @property string $type
 * @property list<string> $options
 * @property bool $required
 */
class CustomFieldDefinition extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const ENTITIES = ['org_unit', 'equipment', 'batch', 'study', 'observation', 'operator'];

    public const TYPES = ['text', 'long_text', 'number', 'decimal', 'integer', 'boolean', 'date', 'datetime', 'select', 'multi_select', 'unit_value'];

    protected $fillable = ['entity', 'key', 'label', 'help', 'type', 'options', 'unit', 'required', 'min', 'max', 'regex', 'sort_order', 'active', 'template_key', 'is_customised'];

    protected $attributes = ['options' => '[]'];

    protected function casts(): array
    {
        return ['options' => 'array', 'required' => 'boolean', 'active' => 'boolean', 'is_customised' => 'boolean', 'min' => 'float', 'max' => 'float', 'sort_order' => 'integer'];
    }

    public function auditLabel(): string
    {
        return "{$this->entity}.{$this->key}";
    }
}
