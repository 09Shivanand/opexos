<?php

namespace App\Modules\Analysis\Http\Controllers;

use App\Modules\Analysis\Services\StudyAnalysisService;
use App\Modules\Analysis\Services\StudyDataset;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Engagement\Models\Study;
use App\Modules\Process\Models\ProcessNode;
use App\Modules\Process\Models\StandardTimeVersion;
use App\Support\Exceptions\DomainRuleViolation;
use App\Support\Http\ApiResponse;
use App\Support\Tenancy\TenantRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Adopting a standard time for a process element. From a study, the value is recomputed on
 * the server from the study's valid observations (never trusted from the client) and the
 * complete calculation is stored as provenance. A manual standard needs a written basis.
 */
final class StandardTimeController
{
    public function __construct(private readonly StudyAnalysisService $analysis, private readonly AuditLogger $audit) {}

    public function index(string $node): JsonResponse
    {
        $model = $this->node($node);
        Gate::authorize('view', $model);

        $versions = StandardTimeVersion::query()->where('process_node_id', $model->id)->with('publisher:id,name')->orderByDesc('published_at')->get();
        $studies = Study::query()->whereIn('id', $versions->pluck('study_id')->filter())->get(['id', 'code', 'name'])->keyBy('id');

        return ApiResponse::ok([
            'current_ms' => $model->standard_time_ms,
            'versions' => $versions->map(fn (StandardTimeVersion $v) => [
                'id' => $v->id,
                'standard_time_ms' => $v->standard_time_ms,
                'method' => $v->method,
                'study' => $v->study_id && isset($studies[$v->study_id]) ? ['id' => $v->study_id, 'code' => $studies[$v->study_id]->code, 'name' => $studies[$v->study_id]->name] : null,
                'inputs' => $v->inputs,
                'note' => $v->note,
                'published_by' => $v->publisher ? ['id' => $v->publisher->id, 'name' => $v->publisher->name] : null,
                'published_at' => $v->published_at->toIso8601String(),
            ])->values(),
        ]);
    }

    public function store(Request $request, string $node): JsonResponse
    {
        $model = $this->node($node);
        Gate::authorize('update', $model);

        $data = $request->validate([
            'method' => ['required', 'in:time_study,manual'],
            'study_id' => ['required_if:method,time_study', 'nullable', 'uuid', TenantRule::exists('studies')],
            'standard_time_ms' => ['required_if:method,manual', 'nullable', 'integer', 'min:1', 'max:86400000'],
            'note' => ['required_if:method,manual', 'nullable', 'string', 'max:1000'],
        ]);

        if ($data['method'] === 'time_study') {
            $study = Study::query()->findOrFail($data['study_id']);
            Gate::authorize('analyse', $study);
            $dataset = new StudyDataset($study, ['element' => ['node:'.$model->id]]);
            $block = $this->analysis->time($dataset)['elements'][0] ?? null;
            if (! $block || $block['standard_time']['standard_ms'] === null) {
                throw new DomainRuleViolation('This study has no valid observations of the element, so no standard time can be derived from it.', 'no_observations');
            }
            $ms = $block['standard_time']['standard_ms'];
            $inputs = [
                'study' => ['id' => $study->id, 'code' => $study->code, 'method' => $study->method],
                'input_hash' => $dataset->inputHash,
                'observations' => $block['stats']['n'],
                'stats' => $block['stats'],
                'standard_time' => $block['standard_time'],
                'sample_size' => $block['sample_size'],
                'outliers' => count($block['outliers']),
                'suspect' => $block['suspect_count'],
            ];
        } else {
            $ms = (int) $data['standard_time_ms'];
            $inputs = ['basis' => 'manual'];
        }

        $version = DB::transaction(function () use ($model, $ms, $data, $inputs) {
            $old = $model->standard_time_ms;
            $model->forceFill(['standard_time_ms' => $ms])->saveQuietly();
            $version = StandardTimeVersion::create([
                'process_node_id' => $model->id,
                'standard_time_ms' => $ms,
                'study_id' => $data['study_id'] ?? null,
                'method' => $data['method'],
                'inputs' => $inputs,
                'note' => $data['note'] ?? null,
                'published_by' => request()->user()->id,
            ]);
            $this->audit->record('process_node.standard_time_published', $model, ['standard_time_ms' => $old], ['standard_time_ms' => $ms], ['version_id' => $version->id, 'method' => $data['method'], 'study_id' => $data['study_id'] ?? null]);

            return $version;
        });

        return ApiResponse::created(['id' => $version->id, 'standard_time_ms' => $ms, 'method' => $version->method, 'inputs' => $version->inputs], 'Standard time published.');
    }

    private function node(string $id): ProcessNode
    {
        abort_unless(Str::isUuid($id), 404);

        return ProcessNode::query()->findOrFail($id);
    }
}
