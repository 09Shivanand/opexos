<?php

namespace App\Modules\Configuration\Services;

use App\Modules\Configuration\Models\IndustryTemplate;
use App\Modules\Configuration\Models\TemplateVersion;
use App\Modules\Kpi\Formula\FormulaParser;
use App\Support\Json\SchemaValidator;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Platform-side catalogue of industry templates. Sources live in resources/templates/<code>/<version>.json;
 * publishing validates them (schema + cross-references + KPI formulas) and stores an immutable version.
 */
final class TemplateRegistry
{
    public function __construct(private readonly TenantContext $context) {}

    public static function directory(): string
    {
        return resource_path('templates');
    }

    /** @return list<array{code: string, version: string, path: string}> */
    public function sources(): array
    {
        $out = [];
        foreach (glob(self::directory().'/*/*.json') as $path) {
            $out[] = ['code' => basename(dirname($path)), 'version' => basename($path, '.json'), 'path' => $path];
        }
        usort($out, fn ($a, $b) => [$a['code'] === 'generic' ? 0 : 1, $a['code'], $a['version']] <=> [$b['code'] === 'generic' ? 0 : 1, $b['code'], $b['version']]);

        return $out;
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return list<string>
     */
    public function validate(array $definition): array
    {
        $errors = SchemaValidator::fromFile(resource_path('schemas/industry-template.schema.json'))->validate($definition);
        if ($errors) {
            return $errors;
        }

        // Cross-references the schema cannot express.
        foreach (['org_levels', 'process_levels'] as $section) {
            $codes = array_column($definition[$section] ?? [], 'code');
            foreach ($definition[$section] ?? [] as $l) {
                foreach ($l['parents'] ?? [] as $p) {
                    if (! in_array($p, $codes, true)) {
                        $errors[] = "/{$section}: level “{$l['code']}” names unknown parent “{$p}”.";
                    }
                }
            }
        }

        $processLevels = array_column($definition['process_levels'] ?? [], 'code');
        if (($definition['code'] ?? '') !== 'generic') {
            $processLevels = [...$processLevels, ...array_column($this->genericDefinition()['process_levels'] ?? [], 'code')];
        }
        $valueCodes = [];
        foreach ([...($definition['classification_schemes'] ?? []), ...(($definition['code'] ?? '') !== 'generic' ? ($this->genericDefinition()['classification_schemes'] ?? []) : [])] as $s) {
            if ($s['code'] === 'value_class') {
                $valueCodes = [...$valueCodes, ...array_column($s['values'], 'code')];
            }
        }
        $keys = [];
        $walk = function (array $nodes, string $path) use (&$walk, &$errors, &$keys, $processLevels, $valueCodes) {
            foreach ($nodes as $i => $n) {
                if (isset($keys[$n['key']])) {
                    $errors[] = "{$path}/{$i}: duplicate key “{$n['key']}”.";
                }
                $keys[$n['key']] = true;
                if (! in_array($n['level'], $processLevels, true)) {
                    $errors[] = "{$path}/{$i}: unknown process level “{$n['level']}”.";
                }
                if (isset($n['value_class']) && ! in_array($n['value_class'], $valueCodes, true)) {
                    $errors[] = "{$path}/{$i}: unknown value class “{$n['value_class']}”.";
                }
                $walk($n['children'] ?? [], "{$path}/{$i}/children");
            }
        };
        $walk($definition['process_library'] ?? [], '/process_library');

        foreach ($definition['kpis'] ?? [] as $i => $kpi) {
            try {
                FormulaParser::parse($kpi['formula']);
            } catch (\Throwable $e) {
                $errors[] = "/kpis/{$i}: formula — {$e->getMessage()}";
            }
        }

        return $errors;
    }

    /** Publish every source file that is not yet published. @return list<string> published "code@version" */
    public function publishAll(): array
    {
        $published = [];
        foreach ($this->sources() as $src) {
            if ($this->publish($src['code'], $src['version'])) {
                $published[] = "{$src['code']}@{$src['version']}";
            }
        }

        return $published;
    }

    /** @return bool true when a new version was stored */
    public function publish(string $code, string $version): bool
    {
        $path = self::directory()."/{$code}/{$version}.json";
        if (! is_file($path)) {
            throw new RuntimeException("Template source {$code}/{$version}.json not found.");
        }
        $raw = (string) file_get_contents($path);
        $definition = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        if (($definition['code'] ?? null) !== $code || ($definition['version'] ?? null) !== $version) {
            throw new RuntimeException("{$code}/{$version}.json declares a different code or version.");
        }
        $errors = $this->validate($definition);
        if ($errors) {
            throw new RuntimeException("Template {$code}@{$version} is invalid:\n - ".implode("\n - ", $errors));
        }

        return $this->context->runAsPlatform(fn () => DB::transaction(function () use ($code, $version, $definition) {
            $template = IndustryTemplate::query()->firstOrCreate(['code' => $code], ['name' => $definition['name'], 'description' => $definition['description'] ?? null]);
            $template->update(['name' => $definition['name'], 'description' => $definition['description'] ?? null]);
            $checksum = hash('sha256', json_encode($definition));

            $existing = TemplateVersion::query()->where('template_id', $template->id)->where('version', $version)->first();
            if ($existing) {
                if ($existing->checksum !== $checksum && $existing->status !== 'draft') {
                    throw new RuntimeException("{$code}@{$version} is already published with different content. Publish a new version instead.");
                }

                return false;
            }

            TemplateVersion::create(['template_id' => $template->id, 'version' => $version, 'definition' => $definition, 'checksum' => $checksum, 'status' => 'published', 'published_at' => now()]);

            return true;
        }));
    }

    public function latest(string $code): ?TemplateVersion
    {
        $template = IndustryTemplate::query()->where('code', $code)->first();

        return $template?->latestPublished();
    }

    /**
     * The newest version of a template, publishing the newest bundled source first when the
     * catalogue does not have it yet (fresh installs, tests, a release that ships a new version).
     */
    public function ensurePublished(string $code): TemplateVersion
    {
        $version = $this->latest($code);
        $sources = array_values(array_filter($this->sources(), fn ($s) => $s['code'] === $code));
        usort($sources, fn ($a, $b) => version_compare($a['version'], $b['version']));
        $newest = $sources ? end($sources)['version'] : null;
        if ($version && ($newest === null || version_compare($version->version, $newest, '>='))) {
            return $version;
        }
        if ($newest === null) {
            throw new RuntimeException("No template source for {$code}.");
        }
        $this->publish($code, $newest);

        return $this->latest($code);
    }

    /** @return array<string, mixed> */
    private function genericDefinition(): array
    {
        static $generic = null;
        if ($generic === null) {
            $files = glob(self::directory().'/generic/*.json');
            sort($files, SORT_NATURAL);
            $generic = $files ? json_decode((string) file_get_contents(end($files)), true) : [];
        }

        return $generic;
    }

    /**
     * Section-by-section difference between two definitions (keys added / changed / removed).
     *
     * @param  array<string, mixed>  $from
     * @param  array<string, mixed>  $to
     * @return array<string, array{added: list<string>, changed: list<string>, removed: list<string>}>
     */
    public static function diff(array $from, array $to): array
    {
        $index = function (array $def, string $section): array {
            $items = $def[$section] ?? [];
            if ($section === 'terminology') {
                return array_map('json_encode', $items);
            }
            if ($section === 'process_library') {
                $flat = [];
                $walk = function (array $nodes) use (&$walk, &$flat) {
                    foreach ($nodes as $n) {
                        $flat[$n['key']] = json_encode(array_diff_key($n, ['children' => 1]));
                        $walk($n['children'] ?? []);
                    }
                };
                $walk($items);

                return $flat;
            }
            $key = $section === 'custom_fields' ? fn ($i) => $i['entity'].'.'.$i['key'] : fn ($i) => $i['code'];
            $out = [];
            foreach ($items as $i) {
                $out[$key($i)] = json_encode($i);
            }

            return $out;
        };

        $result = [];
        foreach (['terminology', 'org_levels', 'process_levels', 'classification_schemes', 'process_library', 'custom_fields', 'kpis', 'report_templates'] as $section) {
            $a = $index($from, $section);
            $b = $index($to, $section);
            $result[$section] = [
                'added' => array_values(array_keys(array_diff_key($b, $a))),
                'changed' => array_values(array_keys(array_filter(array_intersect_key($b, $a), fn ($v, $k) => $a[$k] !== $v, ARRAY_FILTER_USE_BOTH))),
                'removed' => array_values(array_keys(array_diff_key($a, $b))),
            ];
        }

        return $result;
    }
}
