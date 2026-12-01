<?php

namespace App\Modules\Process\Actions;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Configuration\Models\ClassificationScheme;
use App\Modules\Configuration\Models\ClassificationValue;
use App\Modules\Configuration\Models\TemplateVersion;
use App\Modules\Process\Models\ProcessLevelType;
use App\Modules\Process\Models\ProcessNode;
use App\Support\Exceptions\DomainRuleViolation;
use App\Support\Tree\TreeService;
use Illuminate\Support\Facades\DB;

/**
 * Copies chosen subtrees of a template's process library into an organization's process map.
 * Codes and names are kept; template_node_key records provenance. Code conflicts are either
 * skipped (the existing node is reused as parent for the children) or renamed with a suffix.
 */
final class ImportProcessLibrary
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  list<string>  $nodeKeys  chosen library keys (a parent pulls in its whole subtree)
     * @return array{created: int, skipped: int, renamed: int, root_ids: list<string>}
     */
    public function handle(TemplateVersion $version, ?string $organizationId, array $nodeKeys, ?string $parentId = null, ?string $orgUnitId = null, string $onConflict = 'skip'): array
    {
        $library = $version->definition['process_library'] ?? [];
        $selected = $this->select($library, array_flip($nodeKeys), $parentId === null);
        if ($selected === []) {
            throw new DomainRuleViolation('Choose at least one element from the library.', 'nothing_selected');
        }

        $levels = ProcessLevelType::query()->pluck('id', 'code');
        $valueClasses = ClassificationValue::query()
            ->whereIn('scheme_id', ClassificationScheme::query()->where('code', ClassificationScheme::VALUE_CLASS)->select('id'))
            ->pluck('id', 'code');
        $tree = new TreeService(ProcessNode::class, ProcessLevelType::class, 'process element');
        $counts = ['created' => 0, 'skipped' => 0, 'renamed' => 0, 'root_ids' => []];

        // A closure (not an arrow function) so the counts are shared by reference.
        ProcessNode::withoutAuditing(function () use ($selected, $levels, $valueClasses, $tree, $organizationId, $parentId, $orgUnitId, $onConflict, &$counts) {
            DB::transaction(function () use ($selected, $levels, $valueClasses, $tree, $organizationId, $parentId, $orgUnitId, $onConflict, &$counts) {
            $insert = function (array $nodes, ?string $parent) use (&$insert, $levels, $valueClasses, $tree, $organizationId, $orgUnitId, $onConflict, &$counts) {
                foreach ($nodes as $i => $n) {
                    $levelId = $levels[$n['level']] ?? throw new DomainRuleViolation("The workspace has no “{$n['level']}” process level. Apply the template first.", 'missing_process_level');
                    $existing = ProcessNode::query()->whereRaw('lower(code) = ?', [mb_strtolower($n['code'])])
                        ->when($organizationId, fn ($q) => $q->where('organization_id', $organizationId), fn ($q) => $q->whereNull('organization_id'))->first();
                    $code = $n['code'];
                    // Ancestors pulled in to place a nested selection are reused, never duplicated.
                    if ($existing && ($onConflict === 'skip' || ! empty($n['__chain']))) {
                        if (! empty($n['__root'])) {
                            $counts['root_ids'][] = $existing->id;
                        }
                        if (empty($n['__chain'])) {
                            $counts['skipped']++;
                        }
                        $insert($n['children'] ?? [], $existing->id);

                        continue;
                    }
                    if ($existing) {
                        $suffix = 2;
                        while (ProcessNode::query()->whereRaw('lower(code) = ?', [mb_strtolower("{$n['code']}-{$suffix}")])
                            ->when($organizationId, fn ($q) => $q->where('organization_id', $organizationId), fn ($q) => $q->whereNull('organization_id'))->exists()) {
                            $suffix++;
                        }
                        $code = "{$n['code']}-{$suffix}";
                        $counts['renamed']++;
                    }

                    $node = $tree->create([
                        'organization_id' => $organizationId,
                        'parent_id' => $parent,
                        'level_type_id' => $levelId,
                        'org_unit_id' => $orgUnitId,
                        'code' => $code,
                        'name' => $n['name'],
                        'description' => $n['description'] ?? null,
                        'default_value_class_value_id' => isset($n['value_class']) ? ($valueClasses[$n['value_class']] ?? null) : null,
                        'template_node_key' => $n['key'],
                        'sort_order' => $i,
                    ]);
                    $counts['created']++;
                    if (! empty($n['__root'])) {
                        $counts['root_ids'][] = $node->id;
                    }
                    $insert($n['children'] ?? [], $node->id);
                }
            };
            $insert($selected, $parentId);
            });
        });
        $this->audit->record('process_library.imported', null, null, ['template' => $version->definition['code'], 'version' => $version->definition['version'], 'organization_id' => $organizationId, 'created' => $counts['created'], 'skipped' => $counts['skipped'], 'renamed' => $counts['renamed']]);

        return $counts;
    }

    /**
     * Highest selected nodes with their full subtree (selecting a parent includes children),
     * marked __root. When importing at the top of the map, a nested selection is wrapped in
     * its ancestor chain (marked __chain, without siblings) so the level hierarchy holds:
     * choosing a step brings its parent area with it.
     *
     * @param  list<array<string, mixed>>  $nodes
     * @param  array<string, int>  $wanted
     * @param  list<array<string, mixed>>  $chain
     * @return list<array<string, mixed>>
     */
    private function select(array $nodes, array $wanted, bool $withAncestors, array $chain = []): array
    {
        $out = [];
        foreach ($nodes as $n) {
            if (isset($wanted[$n['key']])) {
                $picked = [...$n, '__root' => true];
                if ($withAncestors) {
                    foreach (array_reverse($chain) as $ancestor) {
                        $picked = [...$ancestor, 'children' => [$picked], '__chain' => true];
                    }
                }
                $out[] = $picked;
            } else {
                array_push($out, ...$this->select($n['children'] ?? [], $wanted, $withAncestors, [...$chain, array_diff_key($n, ['children' => 1])]));
            }
        }

        return $out;
    }
}
