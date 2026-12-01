<?php

namespace App\Modules\Organization\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Support\Tenancy\BelongsToTenant;
use App\Support\Tree\TreeLevel;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A tenant-configurable level of the organizational hierarchy. Names come from
 * configuration and templates; the engine only knows "levels", never industry words.
 *
 * @property string $id
 * @property string $code
 * @property string $name
 * @property string $plural_name
 * @property bool $allows_root
 * @property list<string> $allowed_parent_codes
 */
class OrgLevelType extends Model implements TreeLevel
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $fillable = ['code', 'name', 'plural_name', 'sort_order', 'allows_root', 'allowed_parent_codes', 'template_key', 'is_customised'];

    protected $attributes = ['allowed_parent_codes' => '[]', 'allows_root' => false, 'sort_order' => 0];

    protected function casts(): array
    {
        return [
            'allows_root' => 'boolean',
            'allowed_parent_codes' => 'array',
            'sort_order' => 'integer',
            'is_customised' => 'boolean',
        ];
    }

    public function canBeChildOf(?TreeLevel $parent): bool
    {
        return $parent === null
            ? $this->allows_root
            : in_array($parent->code, $this->allowed_parent_codes ?? [], true);
    }

    public function displayName(): string
    {
        return $this->name;
    }

    public function auditLabel(): string
    {
        return $this->name;
    }
}
