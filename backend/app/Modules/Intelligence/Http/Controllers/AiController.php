<?php

namespace App\Modules\Intelligence\Http\Controllers;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Engagement\Models\Project;
use App\Modules\Engagement\Models\Study;
use App\Modules\Improvement\Models\Finding;
use App\Modules\Improvement\Models\Recommendation;
use App\Modules\Intelligence\Models\AiInteraction;
use App\Modules\Intelligence\Services\AiGateway;
use App\Modules\Reporting\Models\ReportNarrative;
use App\Support\Exceptions\DomainRuleViolation;
use App\Support\Http\ApiResponse;
use App\Support\Settings\WorkspaceSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AiController
{
    public function __construct(private readonly AiGateway $ai) {}

    public function status(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('ai.use') || $request->user()->hasPermission('ai.review') || $request->user()->hasPermission('ai.manage'), 403);

        return ApiResponse::ok($this->ai->status());
    }

    public function updateSettings(Request $request, WorkspaceSettings $settings, AuditLogger $audit): JsonResponse
    {
        abort_unless($request->user()->hasPermission('ai.manage'), 403);
        $data = $request->validate([
            'enabled' => ['sometimes', 'boolean'],
            'capabilities' => ['sometimes', 'array'],
            'capabilities.*' => [Rule::in(AiInteraction::CAPABILITIES)],
            'monthly_token_budget' => ['sometimes', 'integer', 'min:0', 'max:1000000000'],
        ]);
        if (! empty($data['enabled']) && ! AiGateway::entitled(app(\App\Support\Tenancy\TenantContext::class)->tenant())) {
            throw new DomainRuleViolation('AI is not included in this workspace\'s plan.', 'ai_not_entitled');
        }
        if (isset($data['capabilities'])) {
            $data['capabilities'] = array_values(array_unique($data['capabilities']));
        }
        $old = $settings->ai();
        $settings->update('ai', $data);
        $audit->record('workspace.ai_settings_updated', null, array_intersect_key($old, $data), $data);

        return ApiResponse::ok($this->ai->status(), 'AI settings saved.');
    }

    public function interactions(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('ai.manage'), 403);
        $q = $this->filtered($request)->with(['user:id,name', 'reviewer:id,name'])->latest('created_at');

        return ApiResponse::ok(collect($q->paginate(min(100, (int) $request->query('per_page', 25)))->items())->map(fn ($i) => self::summary($i, false))->values(),
            null, ['used_this_month' => $this->ai->usedThisMonth()]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        abort_unless(Str::isUuid($id), 404);
        $i = AiInteraction::query()->with(['user:id,name', 'reviewer:id,name'])->findOrFail($id);
        abort_unless($request->user()->hasPermission('ai.manage') || $i->user_id === $request->user()->id, 403);

        return ApiResponse::ok(self::summary($i, true));
    }

    /** Compliance export of the activity log (no prompt contents, only references). */
    public function export(Request $request, AuditLogger $audit): StreamedResponse
    {
        abort_unless($request->user()->hasPermission('ai.manage'), 403);
        $audit->record('ai.activity_exported');
        $q = $this->filtered($request)->with(['user:id,name', 'reviewer:id,name'])->orderBy('created_at');

        return response()->streamDownload(app(\App\Support\Tenancy\TenantContext::class)->carry(function () use ($q) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            \App\Support\Csv\SafeCsv::put($out, ['created_at', 'id', 'capability', 'user', 'provider', 'model', 'prompt_version', 'status', 'failure', 'tokens_in', 'tokens_out', 'latency_ms', 'cost_estimate', 'review_decision', 'reviewer', 'reviewed_at', 'context_refs']);
            $q->chunk(500, function ($rows) use ($out) {
                foreach ($rows as $i) {
                    \App\Support\Csv\SafeCsv::put($out, [$i->created_at?->toIso8601String(), $i->id, $i->capability, $i->user?->name, $i->provider, $i->model, $i->prompt_version, $i->status, $i->failure, $i->tokens_in, $i->tokens_out, $i->latency_ms, $i->cost_estimate, $i->review_decision, $i->reviewer?->name, $i->reviewed_at?->toIso8601String(), implode(' ', $i->context_refs ?? [])]);
                }
            });
            fclose($out);
        }), 'ai-activity-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    // ---- Capabilities ---------------------------------------------------------------------

    public function classifications(Request $request, string $study): JsonResponse
    {
        $s = $this->study($study);
        abort_unless($request->user()->hasPermission('ai.use', $s->organization_id) && (Gate::check('update', $s) || Gate::check('review', $s) || Gate::check('observe', $s)), 403);
        $params = $request->validate(['observation_ids' => ['sometimes', 'array', 'max:200'], 'observation_ids.*' => ['uuid']]);

        return $this->accepted($this->ai->request('classification', $s, $request->user(), $params));
    }

    public function patterns(Request $request, string $study): JsonResponse
    {
        $s = $this->study($study);
        Gate::authorize('analyse', $s);
        abort_unless($request->user()->hasPermission('ai.use', $s->organization_id), 403);

        return $this->accepted($this->ai->request('patterns', $s, $request->user()));
    }

    public function findings(Request $request, string $study): JsonResponse
    {
        $s = $this->study($study);
        Gate::authorize('create', [Finding::class, $s]);
        abort_unless($request->user()->hasPermission('ai.use', $s->organization_id), 403);
        $params = $request->validate(['pattern_ids' => ['sometimes', 'array', 'max:20'], 'pattern_ids.*' => ['uuid']]);

        return $this->accepted($this->ai->request('findings', $s, $request->user(), $params));
    }

    public function recommendations(Request $request, string $finding): JsonResponse
    {
        abort_unless(Str::isUuid($finding), 404);
        $f = Finding::query()->findOrFail($finding);
        if ($f->status !== 'approved') {
            throw new DomainRuleViolation('Recommendations are suggested for approved findings.', 'finding_not_approved');
        }
        Gate::authorize('create', [Recommendation::class, $f]);
        abort_unless($request->user()->hasPermission('ai.use', $f->organization_id), 403);

        return $this->accepted($this->ai->request('recommendations', $f, $request->user()));
    }

    public function narratives(Request $request, string $id, string $scopeType): JsonResponse
    {
        abort_unless(Str::isUuid($id), 404);
        $subject = $scopeType === 'study' ? Study::query()->findOrFail($id) : Project::query()->findOrFail($id);
        Gate::authorize('view', $subject);
        abort_unless($request->user()->hasPermission('ai.use', $subject->organization_id) && $request->user()->hasPermission('reports.generate', $subject->organization_id), 403);
        $params = $request->validate(['sections' => ['sometimes', 'array', 'min:1'], 'sections.*' => [Rule::in(ReportNarrative::SECTIONS)]]);
        if ($scopeType === 'project' && in_array('methodology', $params['sections'] ?? [], true)) {
            $params['sections'] = array_values(array_diff($params['sections'], ['methodology']));
        }

        return $this->accepted($this->ai->request('report_drafting', $subject, $request->user(), $params));
    }

    // ---------------------------------------------------------------------------------------

    private function accepted(AiInteraction $i): JsonResponse
    {
        $i = $i->fresh(['user:id,name', 'reviewer:id,name']);
        $message = match ($i->status) {
            'queued' => 'AI request queued.',
            'succeeded' => 'AI suggestions are ready for review.',
            'rejected_grounding' => 'The AI answer cited figures that are not in the data, so it was discarded.',
            'rejected_policy' => 'The AI answer stated a safety, compliance or quality verdict, which is not allowed for regulated industries, so it was discarded.',
            'rejected_schema' => 'The AI answer was not usable, so it was discarded.',
            default => 'The AI request failed.',
        };

        return ApiResponse::ok(self::summary($i, true), $message, [], 202);
    }

    /** @return array<string, mixed> */
    public static function summary(AiInteraction $i, bool $detail): array
    {
        $out = [
            'id' => $i->id, 'capability' => $i->capability, 'status' => $i->status, 'failure' => $i->failure,
            'subject' => ['type' => $i->subject_type, 'id' => $i->subject_id],
            'user' => $i->user ? ['id' => $i->user->id, 'name' => $i->user->name] : null,
            'provider' => $i->provider, 'model' => $i->model, 'prompt_version' => $i->prompt_version,
            'tokens_in' => $i->tokens_in, 'tokens_out' => $i->tokens_out, 'latency_ms' => $i->latency_ms, 'cost_estimate' => $i->cost_estimate,
            'review_decision' => $i->review_decision, 'reviewer' => $i->reviewer ? ['id' => $i->reviewer->id, 'name' => $i->reviewer->name] : null,
            'reviewed_at' => $i->reviewed_at?->toIso8601String(), 'created_at' => $i->created_at?->toIso8601String(),
            'applied' => (object) $i->applied(),
        ];
        if ($detail) {
            $out['context_refs'] = $i->context_refs;
            $result = $i->output['result'] ?? null;
            $out['confidence'] = $result['confidence'] ?? null;
            $out['assumptions'] = $result['assumptions'] ?? [];
            $out['limitations'] = $result['limitations'] ?? [];
            $out['review_items'] = (object) ($i->review_items ?? []);
        }

        return $out;
    }

    private function filtered(Request $request)
    {
        $f = $request->validate(['capability' => ['sometimes', Rule::in(AiInteraction::CAPABILITIES)], 'status' => ['sometimes', 'string'], 'from' => ['sometimes', 'date'], 'to' => ['sometimes', 'date'], 'user_id' => ['sometimes', 'uuid']]);

        return AiInteraction::query()
            ->when($f['capability'] ?? null, fn ($q, $v) => $q->where('capability', $v))
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($f['user_id'] ?? null, fn ($q, $v) => $q->where('user_id', $v))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', $v))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<=', \Carbon\CarbonImmutable::parse($v)->endOfDay()));
    }

    private function study(string $id): Study
    {
        abort_unless(Str::isUuid($id), 404);

        return Study::query()->findOrFail($id);
    }
}
