<?php

namespace App\Modules\Reporting\Http\Controllers;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Engagement\Models\Project;
use App\Modules\Engagement\Models\Study;
use App\Modules\Files\Models\StoredFile;
use App\Modules\Files\Services\TenantStorage;
use App\Modules\Identity\Models\User;
use App\Modules\Reporting\Jobs\GenerateReport;
use App\Modules\Reporting\Models\ReportRun;
use App\Modules\Reporting\Models\ReportTemplate;
use App\Modules\Reporting\Sections\SectionRegistry;
use App\Support\Exceptions\DomainRuleViolation;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class ReportController
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function templates(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('reports.view'), 403);
        $scope = $request->validate(['scope' => ['sometimes', 'in:study,project']])['scope'] ?? null;
        $list = ReportTemplate::query()->when($scope, fn ($q) => $q->where('scope', $scope))
            ->when(! $request->boolean('all'), fn ($q) => $q->where('active', true))->orderBy('scope')->orderBy('name')->get();

        return ApiResponse::ok($list->map(fn (ReportTemplate $t) => self::templateArray($t))->values());
    }

    public function updateTemplate(Request $request, string $id): JsonResponse
    {
        abort_unless($request->user()->hasPermission('reports.manage_templates'), 403);
        abort_unless(Str::isUuid($id), 404);
        $t = ReportTemplate::query()->findOrFail($id);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:160'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'active' => ['sometimes', 'boolean'],
            'sections' => ['sometimes', 'array', 'min:1', 'max:30'],
            'sections.*.type' => ['required', Rule::in(array_keys(SectionRegistry::SECTIONS))],
        ]);
        if (isset($data['sections'])) {
            $types = array_column($data['sections'], 'type');
            if (count($types) !== count(array_unique($types))) {
                throw new DomainRuleViolation('Each section can appear only once.', 'duplicate_section');
            }
            if ($t->scope === 'project' && array_intersect($types, SectionRegistry::STUDY_ONLY)) {
                throw new DomainRuleViolation('Project reports cannot contain study-only sections ('.implode(', ', array_intersect($types, SectionRegistry::STUDY_ONLY)).').', 'study_only_section');
            }
            $data['sections'] = array_map(fn ($ty) => ['type' => $ty], $types);
        }
        $t->fill($data);
        if ($t->template_key && $t->isDirty()) {
            $t->is_customised = true;
        }
        $t->save();

        return ApiResponse::ok(self::templateArray($t), 'Report template saved.');
    }

    public function index(Request $request, string $id, string $scopeType): JsonResponse
    {
        [$subject] = $this->subject($request->user(), $scopeType, $id, 'view');
        $canGenerate = $request->user()->hasPermission('reports.generate', $subject->organization_id);
        $runs = ReportRun::query()->where('scope_type', $scopeType)->where('scope_id', $subject->id)
            ->when(! $canGenerate, fn ($q) => $q->where('status', 'done'))
            ->with(['template', 'requester', 'file'])->latest()->limit(100)->get();

        return ApiResponse::ok($runs->map(fn (ReportRun $r) => self::runArray($r))->values(), null, ['can_generate' => $canGenerate]);
    }

    public function generate(Request $request, string $id, string $scopeType): JsonResponse
    {
        [$subject] = $this->subject($request->user(), $scopeType, $id, 'generate');
        $data = $request->validate([
            'template' => [$scopeType === 'study' ? 'sometimes' : 'required', 'string', 'max:60'],
            'format' => ['required', Rule::in(ReportRun::FORMATS)],
        ]);
        // A study report defaults to the report template its methodology declares in the registry.
        // A workspace that has not taken the template version with that report yet gets the general study report.
        $defaulted = ! isset($data['template']);
        $data['template'] ??= $subject instanceof \App\Modules\Engagement\Models\Study ? ($subject->methodology()->reportTemplate() ?? 'study_report') : 'study_report';
        $template = ReportTemplate::query()->where('active', true)->where(fn ($q) => Str::isUuid($data['template']) ? $q->whereKey($data['template']) : $q->where('code', $data['template']))->first();
        if (! $template && $defaulted && $scopeType === 'study') {
            $template = ReportTemplate::query()->where('active', true)->where('code', 'study_report')->first();
        }
        if (! $template) {
            throw new DomainRuleViolation('That report template does not exist or is inactive.', 'unknown_template');
        }
        if ($template->scope !== $scopeType) {
            throw new DomainRuleViolation("“{$template->name}” is a {$template->scope} report.", 'template_scope_mismatch');
        }

        $run = ReportRun::create([
            'report_template_id' => $template->id, 'scope_type' => $scopeType, 'scope_id' => $subject->id, 'organization_id' => $subject->organization_id,
            'format' => $data['format'], 'params' => ['template_code' => $template->code], 'requested_by' => $request->user()->id,
        ]);
        GenerateReport::dispatch($run->id, $run->tenant_id);

        return ApiResponse::ok(self::runArray($run->fresh(['template', 'requester', 'file'])), 'Report queued.', [], 202);
    }

    public function show(Request $request, string $run): JsonResponse
    {
        $r = $this->run($request->user(), $run);

        return ApiResponse::ok(self::runArray($r->load(['template', 'requester', 'file'])));
    }

    public function download(Request $request, string $run, TenantStorage $storage): JsonResponse
    {
        $r = $this->run($request->user(), $run);
        if ($r->status !== 'done' || ! $r->file_id) {
            throw new DomainRuleViolation('This report is not ready yet.', 'report_not_ready');
        }
        $file = StoredFile::query()->findOrFail($r->file_id);
        $url = $storage->temporaryUrl($file);
        $this->audit->record('report.downloaded', $r, null, ['run_id' => $r->id, 'format' => $r->format, 'scope_type' => $r->scope_type, 'scope_id' => $r->scope_id]);

        return ApiResponse::ok(['url' => $url, 'file_name' => $file->original_name, 'expires_in_seconds' => (int) config('opexos.files.signed_url_minutes') * 60]);
    }

    public function retry(Request $request, string $run): JsonResponse
    {
        $r = $this->run($request->user(), $run);
        $this->subject($request->user(), $r->scope_type, $r->scope_id, 'generate');
        $new = ReportRun::create([
            'report_template_id' => $r->report_template_id, 'scope_type' => $r->scope_type, 'scope_id' => $r->scope_id, 'organization_id' => $r->organization_id,
            'format' => $r->format, 'params' => [...$r->params, 'retry_of' => $r->id], 'requested_by' => $request->user()->id,
        ]);
        GenerateReport::dispatch($new->id, $new->tenant_id);

        return ApiResponse::ok(self::runArray($new->fresh(['template', 'requester', 'file'])), 'Report queued again.', [], 202);
    }

    /**
     * Reports follow the visibility of what they describe: a study's results (viewers only
     * once it is in review or complete), or the project.
     *
     * @return array{0: Study|Project}
     */
    private function subject(User $user, string $scopeType, string $id, string $ability): array
    {
        abort_unless(in_array($scopeType, ['study', 'project'], true) && Str::isUuid($id), 404);
        $subject = $scopeType === 'study' ? Study::query()->findOrFail($id) : Project::query()->findOrFail($id);
        Gate::authorize('view', $subject);
        abort_unless($user->hasPermission($ability === 'generate' ? 'reports.generate' : 'reports.view', $subject->organization_id), 403);
        if ($subject instanceof Study) {
            abort_unless(Gate::check('analyse', $subject), 403);
        }

        return [$subject];
    }

    private function run(User $user, string $id): ReportRun
    {
        abort_unless(Str::isUuid($id), 404);
        $r = ReportRun::query()->findOrFail($id);
        [$subject] = $this->subject($user, $r->scope_type, $r->scope_id, 'view');
        if ($r->status !== 'done') {
            abort_unless($user->hasPermission('reports.generate', $subject->organization_id), 404);
        }

        return $r;
    }

    /** @return array<string, mixed> */
    public static function templateArray(ReportTemplate $t): array
    {
        return ['id' => $t->id, 'code' => $t->code, 'name' => $t->name, 'description' => $t->description, 'scope' => $t->scope, 'sections' => $t->sections, 'active' => $t->active, 'template_key' => $t->template_key, 'is_customised' => (bool) $t->is_customised];
    }

    /** @return array<string, mixed> */
    public static function runArray(ReportRun $r): array
    {
        return [
            'id' => $r->id,
            'template' => $r->template ? ['id' => $r->template->id, 'code' => $r->template->code, 'name' => $r->template->name] : null,
            'scope_type' => $r->scope_type,
            'scope_id' => $r->scope_id,
            'format' => $r->format,
            'status' => $r->status,
            'error' => $r->error,
            'file_name' => $r->file?->original_name,
            'size_bytes' => $r->file?->size_bytes,
            'ai_sections' => $r->ai_sections,
            'data_snapshot_hash' => $r->data_snapshot_hash,
            'requested_by' => $r->requester ? ['id' => $r->requester->id, 'name' => $r->requester->name] : null,
            'created_at' => $r->created_at?->toIso8601String(),
            'started_at' => $r->started_at?->toIso8601String(),
            'finished_at' => $r->finished_at?->toIso8601String(),
        ];
    }
}
