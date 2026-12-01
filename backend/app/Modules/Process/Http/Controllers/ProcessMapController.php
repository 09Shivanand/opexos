<?php

namespace App\Modules\Process\Http\Controllers;

use App\Modules\Engagement\Models\Study;
use App\Modules\Process\Models\ProcessMap;
use App\Modules\Process\Models\ProcessMapLane;
use App\Modules\Process\Models\ProcessMapStep;
use App\Modules\Process\Models\ProcessMapFlow;
use App\Modules\Process\Services\ProcessMapGraph;
use App\Support\Exceptions\DomainRuleViolation;
use App\Support\Http\ApiResponse;
use App\Support\Tenancy\TenantRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Process maps with swimlanes: drawn for a Process Study or kept as reusable customer maps. */
final class ProcessMapController
{
    public function __construct(private readonly ProcessMapGraph $graph) {}

    /** Reusable (customer-level) maps, to start a study from. */
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('processes.view'), 403);
        $scope = $request->user()->organizationScope('processes.view');
        $maps = ProcessMap::query()->whereNull('study_id')
            ->when($scope !== null, fn ($q) => $q->whereIn('organization_id', $scope))
            ->when($request->query('organization_id'), fn ($q, $o) => $q->where('organization_id', $o))
            ->withCount('steps')->orderBy('name')->get();

        return ApiResponse::ok($maps->map(fn ($m) => ['id' => $m->id, 'organization_id' => $m->organization_id, 'name' => $m->name, 'status' => $m->status, 'version' => $m->version, 'steps' => $m->steps_count])->values());
    }

    public function forStudy(Request $request, string $study): JsonResponse
    {
        $s = $this->study($study);
        Gate::authorize('view', $s);
        $map = ProcessMap::query()->where('study_id', $s->id)->first();

        return ApiResponse::ok($map ? ProcessMapGraph::toArray($map) : null);
    }

    public function show(Request $request, string $map): JsonResponse
    {
        $m = $this->map($map);
        $this->authorizeView($request, $m);

        return ApiResponse::ok(ProcessMapGraph::toArray($m));
    }

    /** Create a map for a study (empty, or copied from a reusable map) or a reusable map. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'study_id' => ['nullable', 'uuid', TenantRule::exists('studies')],
            'organization_id' => ['required_without:study_id', 'nullable', 'uuid', TenantRule::exists('organizations')],
            'copy_from_id' => ['nullable', 'uuid', TenantRule::exists('process_maps')],
            'name' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:2000'],
            'process_node_id' => ['nullable', 'uuid', TenantRule::exists('process_nodes')],
        ]);
        $study = isset($data['study_id']) ? Study::query()->findOrFail($data['study_id']) : null;
        $org = $study?->organization_id ?? $data['organization_id'];
        $this->authorizeManage($request, $org, $study);
        if ($study && ProcessMap::query()->where('study_id', $study->id)->exists()) {
            throw new DomainRuleViolation('This study already has a process map.', 'map_exists');
        }

        $map = DB::transaction(function () use ($data, $study, $org, $request) {
            $map = ProcessMap::create(['organization_id' => $org, 'study_id' => $study?->id, 'process_node_id' => $data['process_node_id'] ?? $study?->process_node_id,
                'name' => $data['name'], 'description' => $data['description'] ?? null, 'created_by' => $request->user()->id]);
            if (! empty($data['copy_from_id'])) {
                $source = ProcessMap::query()->with(['lanes', 'steps', 'flows'])->findOrFail($data['copy_from_id']);
                $this->authorizeView($request, $source);
                $lanes = [];
                foreach ($source->lanes as $l) {
                    $lanes[$l->id] = ProcessMapLane::create(['process_map_id' => $map->id, 'name' => $l->name, 'kind' => $l->kind, 'sort_order' => $l->sort_order])->id;
                }
                $steps = [];
                foreach ($source->steps as $s) {
                    $steps[$s->id] = ProcessMapStep::create(['process_map_id' => $map->id, 'lane_id' => $s->lane_id ? $lanes[$s->lane_id] : null] + $s->only(['type', 'code', 'name', 'description', 'process_node_id', 'value_class_value_id', 'planned_duration_s', 'sort_order', 'x', 'y']))->id;
                }
                foreach ($source->flows as $f) {
                    ProcessMapFlow::create(['process_map_id' => $map->id, 'from_step_id' => $steps[$f->from_step_id], 'to_step_id' => $steps[$f->to_step_id], 'label' => $f->label, 'kind' => $f->kind]);
                }
            }

            return $map;
        });

        return ApiResponse::created(ProcessMapGraph::toArray($map->fresh()), 'Process map created.');
    }

    /** Replace the whole graph (lanes, steps, flows) in one save. */
    public function update(Request $request, string $map): JsonResponse
    {
        $m = $this->map($map);
        $study = $m->study_id ? Study::query()->find($m->study_id) : null;
        $this->authorizeManage($request, $m->organization_id, $study);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:200'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'lanes' => ['present', 'array', 'max:30'],
            'lanes.*.key' => ['required', 'string', 'max:64'],
            'lanes.*.name' => ['required', 'string', 'max:120'],
            'lanes.*.kind' => ['sometimes', Rule::in(ProcessMapLane::KINDS)],
            'steps' => ['required', 'array', 'min:2', 'max:300'],
            'steps.*.key' => ['required', 'string', 'max:64'],
            'steps.*.lane' => ['nullable', 'string', 'max:64'],
            'steps.*.type' => ['required', Rule::in(ProcessMapStep::TYPES)],
            'steps.*.code' => ['nullable', 'string', 'max:40'],
            'steps.*.name' => ['required', 'string', 'max:200'],
            'steps.*.description' => ['nullable', 'string', 'max:1000'],
            'steps.*.process_node_id' => ['nullable', 'uuid', TenantRule::exists('process_nodes')],
            'steps.*.value_class_value_id' => ['nullable', 'uuid', TenantRule::exists('classification_values')],
            'steps.*.planned_duration_s' => ['nullable', 'numeric', 'min:0', 'max:31536000'],
            'steps.*.x' => ['nullable', 'numeric', 'between:-100000,100000'],
            'steps.*.y' => ['nullable', 'numeric', 'between:-100000,100000'],
            'flows' => ['present', 'array', 'max:600'],
            'flows.*.from' => ['required', 'string', 'max:64'],
            'flows.*.to' => ['required', 'string', 'max:64'],
            'flows.*.label' => ['nullable', 'string', 'max:80'],
            'flows.*.kind' => ['sometimes', Rule::in(ProcessMapFlow::KINDS)],
        ]);
        $m->fill(array_intersect_key($data, array_flip(['name', 'description'])))->save();
        $saved = $this->graph->save($m, ['lanes' => $data['lanes'], 'steps' => $data['steps'], 'flows' => $data['flows']]);

        return ApiResponse::ok(ProcessMapGraph::toArray($saved), 'Process map saved.');
    }

    public function publish(Request $request, string $map): JsonResponse
    {
        $m = $this->map($map);
        $study = $m->study_id ? Study::query()->find($m->study_id) : null;
        $this->authorizeManage($request, $m->organization_id, $study);
        if (! ProcessMapStep::query()->where('process_map_id', $m->id)->whereIn('type', ProcessMapStep::TIMED)->exists()) {
            throw new DomainRuleViolation('Add at least one step to observe before publishing.', 'map_empty');
        }
        $m->forceFill(['status' => 'published'])->save();

        return ApiResponse::ok(ProcessMapGraph::toArray($m), 'Process map published; observers can now capture against it.');
    }

    public function destroy(Request $request, string $map): JsonResponse
    {
        $m = $this->map($map);
        $study = $m->study_id ? Study::query()->find($m->study_id) : null;
        $this->authorizeManage($request, $m->organization_id, $study);
        if (DB::table('observations')->whereIn('process_map_step_id', ProcessMapStep::query()->where('process_map_id', $m->id)->select('id'))->exists()) {
            throw new DomainRuleViolation('Observations were recorded against this map.', 'map_in_use');
        }
        $m->delete();

        return ApiResponse::noContent('Process map deleted.');
    }

    private function authorizeView(Request $request, ProcessMap $m): void
    {
        if ($m->study_id) {
            Gate::authorize('view', Study::query()->findOrFail($m->study_id));

            return;
        }
        abort_unless($request->user()->hasPermission('processes.view', $m->organization_id), 403);
    }

    private function authorizeManage(Request $request, string $org, ?Study $study): void
    {
        abort_unless($request->user()->hasPermission('processes.manage', $org), 403);
        if ($study) {
            Gate::authorize('update', $study);
            if (in_array($study->status, Study::CLOSED, true)) {
                throw new DomainRuleViolation('The study is closed.', 'study_closed');
            }
        }
    }

    private function map(string $id): ProcessMap
    {
        abort_unless(Str::isUuid($id), 404);

        return ProcessMap::query()->findOrFail($id);
    }

    private function study(string $id): Study
    {
        abort_unless(Str::isUuid($id), 404);

        return Study::query()->findOrFail($id);
    }
}
