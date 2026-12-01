<?php

namespace App\Modules\Configuration\Models;

use App\Modules\Audit\Concerns\Auditable;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One categorisation the product needs (motion, value class, delay reason, study type ...).
 * Engines look schemes up by code and reason on value semantics, never on labels.
 *
 * @property string $id
 * @property string $code
 * @property string $name
 * @property string $applies_to
 * @property bool $is_multi
 * @property string|null $template_key
 */
class ClassificationScheme extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    /** Scheme codes the engines know how to use. */
    public const VALUE_CLASS = 'value_class';

    public const MOTION = 'motion';

    public const DELAY_REASON = 'delay_reason';

    public const OBSERVATION_TYPE = 'observation_type';

    public const STUDY_TYPE = 'study_type';

    public const FINDING_CATEGORY = 'finding_category';

    public const SEVERITY = 'severity';

    public const SAMPLING_CATEGORY = 'sampling_category';

    /** OEE: what the equipment is doing (semantics running, minor_stop, breakdown, setup, planned_stop, no_demand). */
    public const EQUIPMENT_STATE = 'equipment_state';

    public const EQUIPMENT_TYPE = 'equipment_type';

    public const SKILL_LEVEL = 'skill_level';

    protected $fillable = ['code', 'name', 'description', 'applies_to', 'is_multi', 'is_system', 'sort_order', 'active', 'template_key', 'template_version_id', 'is_customised'];

    protected function casts(): array
    {
        return ['is_multi' => 'boolean', 'is_system' => 'boolean', 'active' => 'boolean', 'is_customised' => 'boolean', 'sort_order' => 'integer'];
    }

    public function values(): HasMany
    {
        return $this->hasMany(ClassificationValue::class, 'scheme_id')->orderBy('sort_order')->orderBy('label');
    }

    /** The scheme with this code, preferring a template's own variant over the generic one. */
    public static function forCode(string $code, ?string $templateKey = null): ?self
    {
        return static::query()->where('code', $code)->where('active', true)
            ->when($templateKey, fn ($q) => $q->where(fn ($w) => $w->where('template_key', $templateKey)->orWhereIn('template_key', ['generic'])->orWhereNull('template_key')))
            ->orderByRaw("CASE WHEN template_key = ? THEN 0 WHEN template_key = 'generic' THEN 2 ELSE 1 END", [$templateKey ?? ''])
            ->first();
    }

    public function auditLabel(): string
    {
        return $this->name;
    }
}
