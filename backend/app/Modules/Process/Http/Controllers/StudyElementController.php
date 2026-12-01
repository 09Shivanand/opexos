<?php

namespace App\Modules\Process\Http\Controllers;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Engagement\Models\Study;
use App\Modules\Engagement\Models\StudyElement;
use App\Modules\Process\Models\ProcessLevelType;
use App\Modules\Process\Models\ProcessNode;
use App\Support\Exceptions\DomainRuleViolation;
use App\Support\Http\ApiResponse;
use App\Support\Tenancy\TenantRule;
use App\Support\Tree\TreeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * What can be observed in a study: the capturable elements of the process map under the
 * study's scope node, plus study-local elements discovered in the field.
 */
final class StudyElementController
{
    public function index(Request $request, string $study): JsonResponse
    {
        $model = $this->study($study);
        Gate::authorize('view', $model);

        return ApiResponse::ok(self::captureList($model));
    }

    /** @return list<array<string, mixed>> */
    public static function captureList(Study $study): array
    {
        // A Process Study observes the timed steps of its published process map, lane by lane.
        if ($study->method === 'process') {
            $map = \App\Modules\Process\Models\ProcessMap::query()->where('study_id', $study->id)->where('status', 'published')->first();
            if (! $map) {
                return [];
            }
            $lanes = \App\Modules\Process\Models\ProcessMapLane::query()->where('process_map_id', $map->id)->pluck('name', 'id');

            return \App\Modules\Process\Models\ProcessMapStep::query()->where('process_map_id', $map->id)
                ->whereIn('type', \App\Modules\Process\Models\ProcessMapStep::TIMED)->orderBy('sort_order')->get()
                ->map(fn ($s) => [
                    'key' => 'step:'.$s->id, 'process_node_id' => null, 'study_element_id' => null, 'process_map_step_id' => $s->id,
                    'code' => $s->code, 'name' => $s->name, 'level' => ucfirst($s->type), 'step_type' => $s->type,
                    'lane' => $s->lane_id ? ($lanes[$s->lane_id] ?? null) : null,
                    'path' => array_values(array_filter([$s->lane_id ? ($lanes[$s->lane_id] ?? null) : null])),
                    'default_value_class_value_id' => $s->value_class_value_id, 'standard_time_ms' => $s->planned_duration_s !== null ? (int) round($s->planned_duration_s * 1000) : null,
                ])->values()->all();
        }

        $nodes = [];
        if ($study->process_node_id) {
            $root = ProcessNode::query()->find($study->process_node_id);
            if ($root) {
                $capturable = ProcessLevelType::query()->where('capturable', true)->pluck('id')->all();
                $byId = ProcessNode::query()->subtreeOf($root)->where('status', 'active')->with('levelType')->get()->keyBy('id');
                foreach ($byId as $node) {
                    if (! in_array($node->level_type_id, $capturable, true)) {
                        continue;
                    }
                    $trail = array_filter(array_map(fn ($id) => $byId[$id]->name ?? null, $node->ancestorIds()));
                    $nodes[] = [
                        'key' => 'node:'.$node->id,
                        'process_node_id' => $node->id,
                        'study_element_id' => null,
                        'code' => $node->code,
                        'name' => $node->name,
                        'level' => $node->levelType->name,
                        'path' => array_values($trail),
                        'default_value_class_value_id' => $node->default_value_class_value_id,
                        'standard_time_ms' => $node->standard_time_ms,
                        'sort' => $node->path,
                    ];
                }
                usort($nodes, fn ($a, $b) => strcmp($a['sort'], $b['sort']));
            }
        }

        $local = StudyElement::query()->where('study_id', $study->id)->whereNull('promoted_node_id')->orderBy('sort_order')->orderBy('name')->get()
            ->map(fn (StudyElement $e) => [
                'key' => 'element:'.$e->id, 'process_node_id' => null, 'study_element_id' => $e->id, 'code' => null, 'name' => $e->name,
                'level' => 'Study element', 'path' => [], 'default_value_class_value_id' => null, 'standard_time_ms' => null, 'sort' => 'zz',
            ])->all();

        return array_map(fn ($e) => array_diff_key($e, ['sort' => 1]), [...$nodes, ...$local]);
    }

    public function store(Request $request, string $study): JsonResponse
    {
        $model = $this->study($study);
        abort_unless(Gate::check('observe', $model) || Gate::check('update', $model), 403);
        $data = $request->validate(['name' => ['required', 'string', 'max:200']]);
        if (StudyElement::query()->where('study_id', $model->id)->whereRaw('lower(name) = ?', [mb_strtolower($data['name'])])->exists()) {
            throw new DomainRuleViolation('This study already has an element with that name.', 'duplicate_element');
        }
        $element = StudyElement::create(['study_id' => $model->id, 'name' => $data['name'], 'created_by' => $request->user()->id, 'sort_order' => StudyElement::query()->where('study_id', $model->id)->count()]);

        return ApiResponse::created(['key' => 'element:'.$element->id, 'study_element_id' => $element->id, 'process_node_id' => null, 'name' => $element->name, 'level' => 'Study element', 'path' => []], 'Element added to this study.');
    }

    /** Promote a study-local element into the shared process map. */
    public function promote(Request $request, string $element, AuditLogger $audit): JsonResponse
    {
        abort_unless(Str::isUuid($element), 404);
        $el = StudyElement::query()->findOrFail($element);
        $study = Study::query()->findOrFail($el->study_id);
        Gate::authorize('view', $study);
        Gate::authorize('create', [ProcessNode::class, $study->organization_id]);
        if ($el->promoted_node_id) {
            throw new DomainRuleViolation('This element is already part of the process map.', 'already_promoted');
        }
        $data = $request->validate([
            'parent_id' => ['required', 'uuid', TenantRule::inOrganization('process_nodes', $study->organization_id)],
            'level_type_id' => ['required', 'uuid', TenantRule::exists('process_level_types')],
            'code' => ['required', 'string', 'max:60', 'regex:/^[A-Za-z0-9][A-Za-z0-9._\/-]*$/'],
            'name' => ['sometimes', 'string', 'max:200'],
        ]);

        $node = DB::transaction(function () use ($el, $study, $data, $audit) {
            if (ProcessNode::query()->where('organization_id', $study->organization_id)->whereRaw('lower(code) = ?', [mb_strtolower($data['code'])])->exists()) {
                throw new DomainRuleViolation('This code is already used in this process map.', 'duplicate_code');
            }
            $node = (new TreeService(ProcessNode::class, ProcessLevelType::class, 'process element'))->create([
                'organization_id' => $study->organization_id, 'parent_id' => $data['parent_id'], 'level_type_id' => $data['level_type_id'],
                'code' => $data['code'], 'name' => $data['name'] ?? $el->name,
            ]);
            $el->update(['promoted_node_id' => $node->id, 'process_node_id' => $node->id]);
            $audit->record('study_element.promoted', $el, null, ['process_node_id' => $node->id]);

            return $node;
        });

        return ApiResponse::ok(['process_node_id' => $node->id, 'name' => $node->name], 'Element added to the process map.');
    }

    private function study(string $id): Study
    {
        abort_unless(Str::isUuid($id), 404);

        return Study::query()->findOrFail($id);
    }
}
