<?php

namespace App\Modules\Kpi\Http\Controllers;

use App\Modules\Analysis\Services\StudyDataset;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Engagement\Models\Study;
use App\Modules\Kpi\Formula\FormulaError;
use App\Modules\Kpi\Formula\FormulaParser;
use App\Modules\Kpi\Models\KpiDefinition;
use App\Modules\Kpi\Services\KpiInputs;
use App\Modules\Kpi\Services\KpiService;
use App\Support\Exceptions\DomainRuleViolation;
use App\Support\Http\ApiResponse;
use App\Support\Tenancy\TenantRule;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** KPI builder: definitions, formula validation, and a preview on a real study. */
final class KpiDefinitionController
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('kpis.view'), 403);
        $defs = KpiDefinition::query()->when($request->query('active') !== null, fn ($q) => $q->where('active', filter_var($request->query('active'), FILTER_VALIDATE_BOOL)))
            ->orderBy('sort_order')->orderBy('name')->get();

        return ApiResponse::ok($defs->map(fn ($d) => KpiService::definitionArray($d))->values());
    }

    public function show(Request $request, string $id): JsonResponse
    {
        abort_unless($request->user()->hasPermission('kpis.view'), 403);

        return ApiResponse::ok(KpiService::definitionArray($this->find($id)));
    }

    /** The variables and functions the formula language accepts, for the editor's autocomplete. */
    public function language(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('kpis.view'), 403);

        return ApiResponse::ok([
            'variables' => collect(FormulaParser::VARIABLES)->map(fn ($d, $k) => ['name' => $k, 'kind' => 'number', 'description' => $d])->values(),
            'series' => collect(FormulaParser::SERIES)->map(fn ($d, $k) => ['name' => $k, 'kind' => 'list', 'description' => $d])->values(),
            'functions' => collect(FormulaParser::FUNCTIONS)->map(fn ($a, $k) => ['name' => $k, 'min_args' => $a[0], 'max_args' => $a[1]])->values(),
        ]);
    }

    public function validateFormula(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('kpis.manage'), 403);
        $formula = (string) $request->validate(['formula' => ['required', 'string', 'max:1000']])['formula'];
        try {
            $ast = FormulaParser::parse($formula);

            return ApiResponse::ok(['valid' => true, 'variables' => FormulaParser::variables($ast), 'error' => null, 'column' => null]);
        } catch (FormulaError $e) {
            return ApiResponse::ok(['valid' => false, 'variables' => [], 'error' => $e->getMessage(), 'column' => $e->column]);
        }
    }

    /** "Test on study": the value this formula would have, with the inputs it used. */
    public function preview(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('kpis.manage'), 403);
        $data = $request->validate([
            'formula' => ['required', 'string', 'max:1000', self::formulaRule()],
            'study_id' => ['required', 'uuid', TenantRule::exists('studies')],
            'filters' => ['sometimes', 'array'],
            ...self::filterRules(),
        ]);
        $study = Study::query()->findOrFail($data['study_id']);
        Gate::authorize('analyse', $study);
        $r = KpiService::evaluate($data['formula'], KpiInputs::compute([new StudyDataset($study)], $data['filters'] ?? []));

        return ApiResponse::ok(['value' => $r['value'], 'inputs' => $r['used'], 'study' => ['id' => $study->id, 'code' => $study->code, 'name' => $study->name]]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('kpis.manage'), 403);
        $data = $request->validate($this->rules(null));
        $def = KpiDefinition::create($data);

        return ApiResponse::created(KpiService::definitionArray($def), 'KPI created.');
    }

    public function update(Request $request, string $id): JsonResponse
    {
        abort_unless($request->user()->hasPermission('kpis.manage'), 403);
        $def = $this->find($id);
        $data = $request->validate($this->rules($def));
        $def->fill($data);
        if ($def->template_key && $def->isDirty()) {
            $def->is_customised = true;
        }
        $def->save();
        $this->recomputeAffected();

        return ApiResponse::ok(KpiService::definitionArray($def->fresh()), 'KPI saved.');
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        abort_unless($request->user()->hasPermission('kpis.manage'), 403);
        $def = $this->find($id);
        if (DB::table('findings')->where('kpi_definition_id', $def->id)->whereNull('deleted_at')->exists() || DB::table('benefits')->where('kpi_definition_id', $def->id)->exists()) {
            throw new DomainRuleViolation('Findings or benefits refer to this KPI. Deactivate it instead.', 'kpi_in_use');
        }
        $def->delete();

        return ApiResponse::noContent('KPI deleted.');
    }

    /** Definitions changed: refresh every scope that has values, on the aggregation queue. */
    private function recomputeAffected(): void
    {
        $studies = DB::table('kpi_values')->where('scope_type', 'study')->distinct()->pluck('scope_id');
        foreach ($studies as $studyId) {
            \App\Modules\Analysis\Jobs\RecomputeStudyAnalysis::dispatch($studyId, (string) app(\App\Support\Tenancy\TenantContext::class)->id());
        }
    }

    /** @return array<string, mixed> */
    private function rules(?KpiDefinition $existing): array
    {
        $req = $existing ? 'sometimes' : 'required';

        return [
            'code' => [$req, 'string', 'max:60', 'regex:/^[a-z][a-z0-9_]*$/', Rule::unique('kpi_definitions', 'code')->where('tenant_id', app(\App\Support\Tenancy\TenantContext::class)->id())->ignore($existing?->id)],
            'name' => [$req, 'string', 'max:160'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'unit' => ['sometimes', 'nullable', 'string', 'max:30'],
            'formula' => [$req, 'string', 'max:1000', self::formulaRule()],
            'aggregation' => ['sometimes', 'in:study,project'],
            'frequency' => ['sometimes', 'in:on_change,daily,weekly'],
            'direction' => ['sometimes', 'in:lower_is_better,higher_is_better,target_band'],
            'target' => ['sometimes', 'nullable', 'numeric', 'required_if:direction,target_band'],
            'warning' => ['sometimes', 'nullable', 'numeric'],
            'critical' => ['sometimes', 'nullable', 'numeric'],
            'display_format' => ['sometimes', 'string', 'regex:/^(number:[0-4]|percent:[0-2]|duration|integer)$/'],
            'filters' => ['sometimes', 'array:element_codes,value_class,semantics'],
            ...self::filterRules(),
            'active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:9999'],
            'methodologies' => ['sometimes', 'array'],
            'methodologies.*' => [Rule::in(\App\Modules\Methodology\MethodologyRegistry::liveKeys())],
            'industries' => ['sometimes', 'array'],
            'industries.*' => ['string', 'max:40'],
            'data_source' => ['sometimes', 'in:observations,sampling,process_map,improvement,manual'],
        ];
    }

    /** @return array<string, mixed> */
    private static function filterRules(): array
    {
        return [
            'filters.element_codes' => ['sometimes', 'array', 'max:100'],
            'filters.element_codes.*' => ['string', 'max:60'],
            'filters.value_class' => ['sometimes', 'array'],
            'filters.value_class.*' => ['in:va,bva,nva'],
            'filters.semantics' => ['sometimes', 'array'],
            'filters.semantics.*' => ['in:waiting,walking,searching,transport,handling,inspection,setup,cleaning,delay,idle,rework,documentation,communication,work'],
        ];
    }

    /** Formula errors are reported with their position. */
    private static function formulaRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            try {
                FormulaParser::parse((string) $value);
            } catch (FormulaError $e) {
                $fail($e->getMessage().'.');
            }
        };
    }

    private function find(string $id): KpiDefinition
    {
        abort_unless(Str::isUuid($id), 404);

        return KpiDefinition::query()->findOrFail($id);
    }
}
