<?php

namespace App\Modules\Improvement\Http\Controllers;

use App\Modules\Engagement\Models\Study;
use App\Modules\Improvement\Models\Finding;
use App\Modules\Improvement\Models\Opportunity;
use App\Modules\Improvement\Models\Recommendation;
use App\Modules\Improvement\Services\EvidenceSnapshot;
use App\Modules\Improvement\Services\OpportunityCalculator;
use App\Support\Exceptions\DomainRuleViolation;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Estimated opportunities on findings. Estimates are labelled as such everywhere. */
final class OpportunityController
{
    public function __construct(private readonly EvidenceSnapshot $snapshots) {}

    public function index(Request $request, string $finding): JsonResponse
    {
        $f = $this->finding($finding);
        Gate::authorize('view', $f);

        return ApiResponse::ok(Opportunity::query()->where('finding_id', $f->id)->orderBy('created_at')->get()->map(fn ($o) => self::toArray($o))->values());
    }

    public function store(Request $request, string $finding): JsonResponse
    {
        $f = $this->finding($finding);
        abort_unless(Gate::check('view', $f) && $request->user()->hasPermission('findings.manage', $f->organization_id), 403);
        $data = $this->validated($request, $f);
        $o = Opportunity::create([...$data, 'finding_id' => $f->id, 'organization_id' => $f->organization_id, 'created_by' => $request->user()->id]);

        return ApiResponse::created(self::toArray($o), 'Opportunity estimated.');
    }

    public function update(Request $request, string $opportunity): JsonResponse
    {
        abort_unless(Str::isUuid($opportunity), 404);
        $o = Opportunity::query()->findOrFail($opportunity);
        $f = $this->finding($o->finding_id);
        abort_unless(Gate::check('view', $f) && $request->user()->hasPermission('findings.manage', $f->organization_id), 403);
        $o->fill($this->validated($request, $f, $o))->save();

        return ApiResponse::ok(self::toArray($o->fresh()), 'Opportunity saved.');
    }

    public function destroy(Request $request, string $opportunity): JsonResponse
    {
        abort_unless(Str::isUuid($opportunity), 404);
        $o = Opportunity::query()->findOrFail($opportunity);
        $f = $this->finding($o->finding_id);
        abort_unless($request->user()->hasPermission('findings.manage', $f->organization_id), 403);
        $o->delete();

        return ApiResponse::noContent('Opportunity removed.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, Finding $f, ?Opportunity $existing = null): array
    {
        $data = $request->validate([
            'title' => [$existing ? 'sometimes' : 'required', 'string', 'max:255'],
            'method' => [$existing ? 'sometimes' : 'required', Rule::in(Opportunity::METHODS)],
            'inputs' => [$existing ? 'sometimes' : 'required', 'array'],
            'inputs.*' => ['nullable', 'numeric'],
            // Optionally take the time saved from the study analysis instead of typing it.
            'time_saved_metric_key' => ['sometimes', 'nullable', 'string', 'max:200'],
            'currency' => ['sometimes', 'nullable', 'regex:/^[A-Z]{3}$/'],
            'value_unit' => ['sometimes', 'nullable', 'string', 'max:30'],
            'basis' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'status' => ['sometimes', 'in:estimated,targeted,withdrawn'],
            'recommendation_id' => ['sometimes', 'nullable', 'uuid'],
        ]);
        if (! empty($data['recommendation_id']) && ! Recommendation::query()->whereKey($data['recommendation_id'])->where('finding_id', $f->id)->exists()) {
            throw new DomainRuleViolation('The recommendation must belong to this finding.', 'invalid_recommendation');
        }
        $method = $data['method'] ?? $existing->method;
        $inputs = array_replace($existing?->inputs ?? [], $data['inputs'] ?? []);
        if (! empty($data['time_saved_metric_key'])) {
            $snap = $this->snapshots->metric(Study::query()->findOrFail($f->study_id), $data['time_saved_metric_key']);
            if (! is_numeric($snap['value'])) {
                throw new DomainRuleViolation('That metric is not a number of seconds.', 'invalid_metric_key');
            }
            $inputs['time_saved_s'] = (float) $snap['value'];
            $inputs['time_saved_source'] = $data['time_saved_metric_key'];
        }
        $currency = array_key_exists('currency', $data) ? $data['currency'] : $existing?->currency;
        try {
            $calc = OpportunityCalculator::compute($method, $inputs, $currency, $data['value_unit'] ?? null, $data['basis'] ?? $existing?->basis);
        } catch (\InvalidArgumentException $e) {
            [$field, $message] = explode('|', $e->getMessage(), 2);
            throw \Illuminate\Validation\ValidationException::withMessages([$field => [$message]]);
        }

        return array_filter([
            'title' => $data['title'] ?? null, 'method' => $method, 'inputs' => $inputs, 'currency' => $currency,
            'estimated_value' => $calc['value'], 'value_unit' => $calc['unit'], 'basis' => $calc['basis'],
            'status' => $data['status'] ?? null, 'recommendation_id' => $data['recommendation_id'] ?? null,
        ], fn ($v) => $v !== null) + (array_key_exists('recommendation_id', $data) ? ['recommendation_id' => $data['recommendation_id']] : []);
    }

    /** @return array<string, mixed> */
    public static function toArray(Opportunity $o): array
    {
        return [
            'id' => $o->id, 'finding_id' => $o->finding_id, 'recommendation_id' => $o->recommendation_id, 'title' => $o->title, 'method' => $o->method,
            'inputs' => $o->inputs, 'estimated_value' => $o->estimated_value, 'value_unit' => $o->value_unit, 'currency' => $o->currency,
            'basis' => $o->basis, 'status' => $o->status, 'kind' => 'estimate', 'label' => 'Estimated opportunity — not a realised saving',
            'created_at' => $o->created_at?->toIso8601String(),
        ];
    }

    private function finding(string $id): Finding
    {
        abort_unless(Str::isUuid($id), 404);

        return Finding::query()->findOrFail($id);
    }
}
