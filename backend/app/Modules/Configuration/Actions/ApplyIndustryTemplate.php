<?php

namespace App\Modules\Configuration\Actions;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Configuration\Models\ClassificationScheme;
use App\Modules\Configuration\Models\ClassificationValue;
use App\Modules\Configuration\Models\CustomFieldDefinition;
use App\Modules\Configuration\Models\TemplateApplication;
use App\Modules\Configuration\Models\TemplateVersion;
use App\Modules\Configuration\Models\Terminology;
use App\Modules\Identity\Models\User;
use App\Modules\Kpi\Models\KpiDefinition;
use App\Modules\Organization\Models\OrgLevelType;
use App\Modules\Organization\Models\OrgUnit;
use App\Modules\Process\Models\ProcessLevelType;
use App\Modules\Process\Models\ProcessNode;
use App\Modules\Reporting\Models\ReportTemplate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Materialises a published template version into the current workspace (copy-on-write):
 *  - every row carries template_key (+ version where tracked) as provenance;
 *  - rows a person edited (is_customised) are never overwritten;
 *  - re-applying the same version changes nothing (idempotent);
 *  - unused, un-customised levels from other templates are pruned so the vocabulary stays clean.
 * The process library is not inserted here; it is imported per organization (ImportProcessLibrary).
 */
final class ApplyIndustryTemplate
{
    public const SECTIONS = ['terminology', 'org_levels', 'process_levels', 'classification_schemes', 'custom_fields', 'kpis', 'report_templates'];

    /** @var array<string, array{created: int, updated: int, unchanged: int, kept_customised: int, removed: int}> */
    private array $summary = [];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  list<string>|null  $sections  limit to these sections (upgrade flow)
     * @return array<string, mixed>
     */
    public function handle(TemplateVersion $version, ?User $actor = null, ?string $organizationId = null, ?array $sections = null, bool $prune = true): array
    {
        $this->summary = [];
        $def = $version->definition;
        $key = $def['code'];
        $sections ??= self::SECTIONS;

        return DB::transaction(fn () => Terminology::withoutAuditing(fn () => $this->apply($def, $key, $sections, $version, $actor, $organizationId, $prune)));
    }

    /**
     * @param  array<string, mixed>  $def
     * @param  list<string>  $sections
     * @return array<string, mixed>
     */
    private function apply(array $def, string $key, array $sections, TemplateVersion $version, ?User $actor, ?string $organizationId, bool $prune): array
    {
        {
            if (in_array('terminology', $sections, true)) {
                foreach ($def['terminology'] ?? [] as $termKey => $t) {
                    $this->upsert('terminology', Terminology::query()->where('key', $termKey)->where('locale', 'en')->first(), fn () => new Terminology(['key' => $termKey, 'locale' => 'en']), ['singular' => $t['one'], 'plural' => $t['other'], 'template_key' => $key]);
                }
            }

            foreach (['org_levels' => OrgLevelType::class, 'process_levels' => ProcessLevelType::class] as $section => $class) {
                if (! in_array($section, $sections, true) || empty($def[$section])) {
                    continue;
                }
                foreach ($def[$section] as $i => $l) {
                    $values = ['name' => $l['name'], 'plural_name' => $l['plural'], 'allows_root' => (bool) ($l['root'] ?? false), 'allowed_parent_codes' => $l['parents'] ?? [], 'sort_order' => ($i + 1) * 10, 'template_key' => $key];
                    if ($section === 'process_levels') {
                        $values['capturable'] = (bool) ($l['capturable'] ?? false);
                    }
                    $this->upsert($section, $class::query()->where('code', $l['code'])->first(), fn () => new $class(['code' => $l['code']]), $values);
                }
                if ($prune && $key !== 'generic') {
                    $this->prune($section, $class, array_column($def[$section], 'code'));
                }
            }

            if (in_array('classification_schemes', $sections, true)) {
                foreach ($def['classification_schemes'] ?? [] as $si => $s) {
                    $scheme = ClassificationScheme::query()->where('template_key', $key)->where('code', $s['code'])->first();
                    $scheme = $this->upsert('classification_schemes', $scheme, fn () => new ClassificationScheme(['code' => $s['code'], 'template_key' => $key]), [
                        'name' => $s['name'], 'description' => $s['description'] ?? null, 'applies_to' => $s['applies_to'], 'is_multi' => (bool) ($s['multi'] ?? false),
                        'is_system' => $key === 'generic', 'sort_order' => $si, 'template_version_id' => $version->id,
                    ]) ?? $scheme;
                    foreach ($s['values'] as $vi => $v) {
                        $this->upsert('classification_values', ClassificationValue::query()->where('scheme_id', $scheme->id)->where('code', $v['code'])->first(), fn () => new ClassificationValue(['scheme_id' => $scheme->id, 'code' => $v['code']]), [
                            'label' => $v['label'], 'description' => $v['description'] ?? null, 'semantic' => $v['semantic'] ?? null, 'color' => $v['color'] ?? null,
                            'icon' => $v['icon'] ?? null, 'meta' => $v['meta'] ?? [], 'sort_order' => $vi, 'template_key' => $key,
                        ]);
                    }
                }
            }

            if (in_array('custom_fields', $sections, true)) {
                foreach ($def['custom_fields'] ?? [] as $fi => $f) {
                    $this->upsert('custom_fields', CustomFieldDefinition::query()->where('entity', $f['entity'])->where('key', $f['key'])->first(), fn () => new CustomFieldDefinition(['entity' => $f['entity'], 'key' => $f['key']]), [
                        'label' => $f['label'], 'help' => $f['help'] ?? null, 'type' => $f['type'], 'options' => $f['options'] ?? [], 'unit' => $f['unit'] ?? null,
                        'required' => (bool) ($f['required'] ?? false), 'min' => $f['min'] ?? null, 'max' => $f['max'] ?? null, 'sort_order' => $fi, 'template_key' => $key,
                    ]);
                }
            }

            if (in_array('kpis', $sections, true)) {
                foreach ($def['kpis'] ?? [] as $ki => $k) {
                    $this->upsert('kpis', KpiDefinition::query()->where('code', $k['code'])->first(), fn () => new KpiDefinition(['code' => $k['code']]), [
                        'name' => $k['name'], 'description' => $k['description'] ?? null, 'unit' => $k['unit'] ?? null, 'formula' => $k['formula'],
                        'aggregation' => $k['aggregation'] ?? 'study', 'direction' => $k['direction'] ?? 'lower_is_better',
                        'target' => $k['target'] ?? null, 'warning' => $k['warning'] ?? null, 'critical' => $k['critical'] ?? null,
                        'display_format' => $k['display_format'] ?? 'number:1', 'filters' => $k['filters'] ?? [], 'sort_order' => $ki, 'template_key' => $key,
                        'methodologies' => $k['methodologies'] ?? [], 'industries' => $k['industries'] ?? ($key === 'generic' ? [] : [$key]), 'data_source' => $k['data_source'] ?? 'observations',
                    ]);
                }
            }

            if (in_array('report_templates', $sections, true)) {
                foreach ($def['report_templates'] ?? [] as $r) {
                    $this->upsert('report_templates', ReportTemplate::query()->where('code', $r['code'])->first(), fn () => new ReportTemplate(['code' => $r['code']]), [
                        'name' => $r['name'], 'description' => $r['description'] ?? null, 'scope' => $r['scope'], 'sections' => $r['sections'], 'template_key' => $key,
                    ]);
                }
            }

            $application = TemplateApplication::create([
                'template_version_id' => $version->id,
                'organization_id' => $organizationId,
                'applied_by' => $actor?->id,
                'summary' => $this->summary,
            ]);
            $this->audit->record('template.applied', null, null, ['template' => $key, 'version' => $def['version'], 'organization_id' => $organizationId], ['summary' => $this->summary], $actor);

            return ['application_id' => $application->id, 'template' => $key, 'version' => $def['version'], 'summary' => $this->summary];
        }
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function upsert(string $section, ?Model $existing, callable $make, array $values): ?Model
    {
        $this->summary[$section] ??= ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'kept_customised' => 0, 'removed' => 0];

        if ($existing && $existing->getAttribute('is_customised')) {
            $this->summary[$section]['kept_customised']++;

            return $existing;
        }

        $model = $existing ?? $make();
        $model->fill($values);
        if (! $model->exists) {
            $model->save();
            $this->summary[$section]['created']++;
        } elseif ($model->isDirty()) {
            $model->save();
            $this->summary[$section]['updated']++;
        } else {
            $this->summary[$section]['unchanged']++;
        }

        return $model;
    }

    /** @param class-string<Model> $class @param list<string> $keep */
    private function prune(string $section, string $class, array $keep): void
    {
        $used = $class === OrgLevelType::class
            ? OrgUnit::withTrashed()->distinct()->pluck('level_type_id')->all()
            : ProcessNode::withTrashed()->distinct()->pluck('level_type_id')->all();

        $class::query()->whereNotIn('code', $keep)->where('is_customised', false)->whereNotIn('id', $used)->get()
            ->each(function (Model $level) use ($section, $class, $keep) {
                $level->delete();
                $this->summary[$section]['removed']++;
            });

        // Drop dangling parent references.
        $class::query()->get()->each(function (Model $l) {
            $codes = $l->getAttribute('allowed_parent_codes') ?? [];
            $valid = array_values(array_intersect($codes, $l->newQuery()->pluck('code')->all()));
            if ($valid !== $codes) {
                $l->setAttribute('allowed_parent_codes', $valid);
                $l->save();
            }
        });
    }
}
