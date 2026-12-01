<?php

namespace App\Modules\Observation\Http\Controllers;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Engagement\Models\Study;
use App\Modules\Files\Services\TenantStorage;
use App\Modules\Observation\Actions\CaptureObservation;
use App\Modules\Observation\Actions\ReviseObservation;
use App\Modules\Observation\Http\Resources\ObservationResource;
use App\Modules\Observation\Models\Observation;
use App\Modules\Observation\Models\ObservationAttachment;
use App\Modules\Observation\Models\ObservationSession;
use App\Support\Exceptions\DomainRuleViolation;
use App\Support\Http\ApiResponse;
use App\Support\Http\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class ObservationController
{
    public const BATCH_LIMIT = 200;

    // ---- Sessions ------------------------------------------------------------------------

    public function openSession(Request $request, string $study): JsonResponse
    {
        $model = $this->study($study);
        Gate::authorize('observe', $model);
        if (! $model->isOpenForCapture()) {
            throw new DomainRuleViolation('This study is not open for capture.', 'study_closed');
        }
        $data = $request->validate([
            'client_uuid' => ['required', 'uuid'],
            'mode' => ['required', Rule::in(ObservationSession::MODES)],
            'device_label' => ['nullable', 'string', 'max:120'],
            'started_at' => ['nullable', 'date'],
        ]);

        $existing = ObservationSession::query()->where('client_uuid', $data['client_uuid'])->first();
        if ($existing) {
            abort_unless($existing->study_id === $model->id && $existing->observer_id === $request->user()->id, 409, 'This session id is already in use.');

            return ApiResponse::ok($this->presentSession($existing));
        }

        $session = ObservationSession::create([...$data, 'study_id' => $model->id, 'observer_id' => $request->user()->id, 'started_at' => $data['started_at'] ?? now()]);

        return ApiResponse::created($this->presentSession($session), 'Capture session started.');
    }

    public function sessions(Request $request, string $study): JsonResponse
    {
        $model = $this->study($study);
        Gate::authorize('view', $model);
        $sessions = ObservationSession::query()->where('study_id', $model->id)->with('observer:id,name')->withCount('observations')
            ->when($request->boolean('mine'), fn ($q) => $q->where('observer_id', $request->user()->id))
            ->orderByDesc('started_at')->limit(200)->get()->map(fn ($s) => $this->presentSession($s));

        return ApiResponse::ok($sessions);
    }

    public function submitSession(Request $request, string $session, ReviseObservation $revise): JsonResponse
    {
        abort_unless(Str::isUuid($session), 404);
        $s = ObservationSession::query()->findOrFail($session);
        Gate::authorize('observe', Study::query()->findOrFail($s->study_id));

        return ApiResponse::ok($this->presentSession($revise->submitSession($s, $request->user())->loadCount('observations')), 'Session submitted.');
    }

    // ---- Capture -------------------------------------------------------------------------

    public function store(Request $request, string $study, CaptureObservation $capture): JsonResponse
    {
        $model = $this->study($study);
        Gate::authorize('observe', $model);
        $result = $capture->handle($model, $request->user(), $request->all());
        $resource = new ObservationResource($result['observation']->load(['processNode', 'studyElement', 'processMapStep', 'location']));

        return $result['created'] ? ApiResponse::created($resource) : ApiResponse::ok($resource, 'Already recorded.');
    }

    /** Replays a queue of offline captures; each item succeeds or fails on its own. */
    public function batch(Request $request, string $study, CaptureObservation $capture): JsonResponse
    {
        $model = $this->study($study);
        Gate::authorize('observe', $model);
        $items = $request->validate(['items' => ['required', 'array', 'min:1', 'max:'.self::BATCH_LIMIT]])['items'];

        $capture->prime(array_map(fn ($item) => is_array($item) ? ($item['client_uuid'] ?? null) : null, $items));
        $results = [];
        foreach ($items as $i => $item) {
            $uuid = is_array($item) ? ($item['client_uuid'] ?? null) : null;
            try {
                $r = DB::transaction(fn () => $capture->handle($model, $request->user(), is_array($item) ? $item : [], withRelations: false));
                $results[] = ['index' => $i, 'client_uuid' => $uuid, 'status' => $r['created'] ? 'created' : 'existing', 'id' => $r['observation']->id, 'cycle_no' => $r['observation']->cycle_no];
            } catch (ValidationException $e) {
                $results[] = ['index' => $i, 'client_uuid' => $uuid, 'status' => 'invalid', 'error' => ['code' => 'validation_failed', 'details' => $e->errors()]];
            } catch (DomainRuleViolation $e) {
                $results[] = ['index' => $i, 'client_uuid' => $uuid, 'status' => 'rejected', 'error' => ['code' => $e->errorCode, 'message' => $e->getMessage()]];
            } catch (Throwable $e) {
                report($e);
                $results[] = ['index' => $i, 'client_uuid' => $uuid, 'status' => 'error', 'error' => ['code' => 'server_error', 'message' => 'Could not be saved. It will be retried.']];
            }
        }

        $summary = collect($results)->countBy('status')->all();

        return ApiResponse::ok($results, meta: ['summary' => $summary]);
    }

    // ---- Read ----------------------------------------------------------------------------

    public function index(Request $request, string $study): JsonResponse|StreamedResponse
    {
        $model = $this->study($study);
        Gate::authorize('view', $model);
        $request->validate([
            'filter.status' => ['nullable', Rule::in(['draft', 'submitted', 'superseded', 'voided', 'current'])],
            'filter.data_quality' => ['nullable', Rule::in(['ok', 'suspect', 'excluded'])],
            'filter.process_node_id' => ['nullable', 'uuid'], 'filter.observer_id' => ['nullable', 'uuid'], 'filter.operator_id' => ['nullable', 'uuid'],
            'filter.batch_id' => ['nullable', 'uuid'], 'filter.shift_id' => ['nullable', 'uuid'], 'filter.session_id' => ['nullable', 'uuid'],
            'filter.study_element_id' => ['nullable', 'uuid'], 'filter.process_map_step_id' => ['nullable', 'uuid'], 'filter.location_id' => ['nullable', 'uuid'],
            'filter.team_id' => ['nullable', 'uuid'], 'filter.equipment_id' => ['nullable', 'uuid'], 'filter.case_ref' => ['nullable', 'string', 'max:80'],
            'filter.ids' => ['nullable', 'string', 'max:20000'],
            // Trace an analysis figure back to its rows: element keys as the analysis reports them.
            'filter.element' => ['nullable', 'regex:/^(node|element|step):[0-9a-f-]{36}$/'],
            'filter.from' => ['nullable', 'date'], 'filter.to' => ['nullable', 'date'], 'format' => ['nullable', 'in:json,csv'],
        ]);
        $user = $request->user();
        // Field observers (without manage/review) see their own captures.
        $ownOnly = ! $user->hasPermission('studies.manage', $model->organization_id) && ! $user->hasPermission('studies.review', $model->organization_id) && $user->hasPermission('studies.observe', $model->organization_id);
        if (! $ownOnly && ! $model->resultsVisibleTo($user)) {
            abort(403, 'Observations become visible once the study is under review.');
        }

        $query = Observation::query()->where('study_id', $model->id)
            ->with(['observer:id,name', 'processNode:id,code,name', 'studyElement:id,name', 'processMapStep:id,code,name,type', 'location:id,code,name', 'operator', 'shift', 'batch', 'classifications.value'])
            ->withCount('attachments')
            ->when($ownOnly, fn ($q) => $q->where('observer_id', $user->id))
            ->when($request->input('filter.status'), fn ($q, $v) => $v === 'current' ? $q->whereIn('status', ['draft', 'submitted']) : $q->where('status', $v))
            ->when($request->input('filter.data_quality'), fn ($q, $v) => $q->where('data_quality', $v));
        if ($el = $request->input('filter.element')) {
            [$type, $id] = explode(':', $el, 2);
            $query->where(['node' => 'process_node_id', 'element' => 'study_element_id', 'step' => 'process_map_step_id'][$type], $id);
        }
        if ($ids = $request->input('filter.ids')) {
            $query->whereIn('id', array_filter(explode(',', $ids), fn ($x) => \Illuminate\Support\Str::isUuid($x)));
        }
        foreach (['process_node_id', 'observer_id', 'operator_id', 'batch_id', 'shift_id', 'session_id', 'study_element_id', 'process_map_step_id', 'location_id', 'team_id', 'equipment_id', 'case_ref'] as $f) {
            $query->when($request->input("filter.{$f}"), fn ($q, $v) => $q->where($f, $v));
        }
        $query->when($request->input('filter.from'), fn ($q, $v) => $q->where('started_at', '>=', $v))
            ->when($request->input('filter.to'), fn ($q, $v) => $q->where('started_at', '<=', $v));

        if ($request->input('format') === 'csv') {
            abort_unless($user->hasPermission('observations.export', $model->organization_id), 403);

            return $this->csv($model, $query, $request);
        }

        ListQuery::sort($query, $request, ['started_at' => 'started_at', 'duration_ms' => 'duration_ms', 'cycle_no' => 'cycle_no', 'captured_at' => 'captured_at'], '-started_at');

        return ApiResponse::paginated(ListQuery::paginate($query, $request, 50), ObservationResource::class);
    }

    public function show(Request $request, string $observation): JsonResponse
    {
        $o = $this->observation($observation);
        Gate::authorize('view', $o->study);
        $o->load(['observer:id,name', 'processNode', 'studyElement', 'processMapStep', 'location', 'operator', 'shift', 'batch', 'classifications.value', 'attachments.file']);
        $chain = [];
        $cursor = $o;
        while ($cursor->supersedes_id && count($chain) < 50) {
            $cursor = Observation::query()->find($cursor->supersedes_id);
            $chain[] = ['id' => $cursor->id, 'status' => $cursor->status, 'duration_ms' => $cursor->duration_ms, 'correction_reason' => $cursor->correction_reason, 'submitted_at' => $cursor->submitted_at?->toIso8601String()];
        }
        $successor = Observation::query()->where('supersedes_id', $o->id)->value('id');

        return ApiResponse::ok([
            ...(new ObservationResource($o))->resolve($request),
            'attachments' => $o->attachments->map(fn ($a) => ['id' => $a->id, 'kind' => $a->kind, 'caption' => $a->caption, 'file_name' => $a->file?->original_name, 'size_bytes' => $a->file?->size_bytes])->values(),
            'previous_versions' => $chain,
            'superseded_by' => $successor,
        ]);
    }

    // ---- Change --------------------------------------------------------------------------

    public function update(Request $request, string $observation, ReviseObservation $revise): JsonResponse
    {
        $o = $this->observation($observation);
        Gate::authorize('observe', $o->study);

        return ApiResponse::ok(new ObservationResource($revise->editDraft($o, $request->user(), $request->all())->load(['processNode', 'studyElement', 'processMapStep', 'location'])), 'Draft saved.');
    }

    public function destroy(Request $request, string $observation): JsonResponse
    {
        $o = $this->observation($observation);
        Gate::authorize('observe', $o->study);
        if ($o->status !== 'draft' || $o->observer_id !== $request->user()->id) {
            throw new DomainRuleViolation('Only your own drafts can be discarded.', 'not_your_draft');
        }
        DB::transaction(function () use ($o) {
            DB::table('sampling_slots')->where('observation_id', $o->id)->update(['observation_id' => null, 'status' => 'due']);
            $o->classifications()->delete();
            $o->delete();
        });

        return ApiResponse::noContent('Draft discarded.');
    }

    public function correct(Request $request, string $observation, ReviseObservation $revise): JsonResponse
    {
        $o = $this->observation($observation);
        $study = $o->study;
        abort_unless(($study->isMember($request->user()) && $o->observer_id === $request->user()->id && Gate::check('observe', $study)) || Gate::check('review', $study), 403);
        $reason = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:1000']])['reason'];
        $new = $revise->correct($o, $request->user(), $request->except('reason'), $reason);

        return ApiResponse::created(new ObservationResource($new->load(['processNode', 'studyElement', 'processMapStep', 'location'])), 'Correction recorded. The original is kept.');
    }

    public function void(Request $request, string $observation, ReviseObservation $revise): JsonResponse
    {
        $o = $this->observation($observation);
        Gate::authorize('review', $o->study);
        $reason = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:1000']])['reason'];

        return ApiResponse::ok(new ObservationResource($revise->void($o, $request->user(), $reason)->load(['processNode', 'studyElement', 'processMapStep', 'location'])), 'Observation voided. It is excluded from analysis.');
    }

    public function quality(Request $request, string $observation, ReviseObservation $revise): JsonResponse
    {
        $o = $this->observation($observation);
        Gate::authorize('review', $o->study);
        $data = $request->validate(['data_quality' => ['required', Rule::in(['ok', 'suspect', 'excluded'])], 'reason' => ['nullable', 'string', 'max:500', 'required_if:data_quality,excluded']]);

        return ApiResponse::ok(new ObservationResource($revise->setQuality($o, $data['data_quality'], $data['reason'] ?? null)->load(['processNode', 'studyElement', 'processMapStep', 'location'])), 'Data quality updated.');
    }

    // ---- Evidence ------------------------------------------------------------------------

    public function attach(Request $request, string $observation, TenantStorage $storage, AuditLogger $audit): JsonResponse
    {
        $o = $this->observation($observation);
        abort_unless(Gate::check('observe', $o->study) || Gate::check('update', $o->study), 403);
        $data = $request->validate(['file' => ['required', 'file', 'max:204800'], 'kind' => ['nullable', Rule::in(['photo', 'video', 'audio', 'document'])], 'caption' => ['nullable', 'string', 'max:500']]);

        $file = $storage->store($request->file('file'), 'evidence');
        $kind = $data['kind'] ?? match (true) {
            str_starts_with($file->mime_type, 'image/') => 'photo',
            str_starts_with($file->mime_type, 'video/') => 'video',
            str_starts_with($file->mime_type, 'audio/') => 'audio',
            default => 'document',
        };
        $a = ObservationAttachment::create(['observation_id' => $o->id, 'file_id' => $file->id, 'kind' => $kind, 'caption' => $data['caption'] ?? null, 'uploaded_by' => $request->user()->id]);
        $audit->record('observation.evidence_added', $o->study, null, ['observation_id' => $o->id, 'file' => $file->original_name, 'kind' => $kind]);

        return ApiResponse::created(['id' => $a->id, 'kind' => $kind, 'caption' => $a->caption, 'file_name' => $file->original_name, 'size_bytes' => $file->size_bytes], 'Evidence attached.');
    }

    public function attachmentUrl(Request $request, string $attachment, TenantStorage $storage): JsonResponse
    {
        abort_unless(Str::isUuid($attachment), 404);
        $a = ObservationAttachment::query()->with('file')->findOrFail($attachment);
        $o = Observation::query()->findOrFail($a->observation_id);
        Gate::authorize('view', $o->study);

        return ApiResponse::ok(['url' => $storage->temporaryUrl($a->file), 'expires_in_seconds' => (int) config('opexos.files.signed_url_minutes') * 60]);
    }

    // ---- Helpers -------------------------------------------------------------------------

    private function csv(Study $study, $query, Request $request): StreamedResponse
    {
        $names = \App\Modules\Operations\Http\Resources\OperatorResource::namesVisible($request);
        app(AuditLogger::class)->record('observations.exported', $study, metadata: ['format' => 'csv']);

        return response()->streamDownload(app(\App\Support\Tenancy\TenantContext::class)->carry(function () use ($query, $names) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            \App\Support\Csv\SafeCsv::put($out, ['observation_id', 'status', 'supersedes_id', 'correction_reason', 'data_quality', 'observer', 'element_code', 'element', 'cycle_no', 'started_at', 'ended_at', 'duration_seconds', 'performance_rating', 'operator_code', 'operator_name', 'shift', 'batch', 'quantity', 'reject_quantity', 'unit', 'classifications', 'notes', 'tags']);
            $query->orderBy('started_at')->chunk(500, function ($rows) use ($out, $names) {
                foreach ($rows as $o) {
                    \App\Support\Csv\SafeCsv::put($out, [
                        $o->id, $o->status, $o->supersedes_id, $o->correction_reason, $o->data_quality, $o->observer?->name,
                        $o->processNode?->code, $o->processNode?->name ?? $o->studyElement?->name, $o->cycle_no,
                        $o->started_at?->toIso8601String(), $o->ended_at?->toIso8601String(), round($o->duration_ms / 1000, 3), $o->performance_rating,
                        $o->operator?->code, $names ? $o->operator?->display_name : null, $o->shift?->code, $o->batch?->batch_no, $o->quantity, $o->reject_quantity, $o->unit,
                        $o->classifications->map(fn ($c) => ($c->value?->label ?? '').($c->source === 'ai' ? ' (AI suggestion)' : ''))->implode('; '),
                        $o->notes, implode('; ', $o->tags ?? []),
                    ]);
                }
            });
            fclose($out);
        }), 'observations-'.$study->code.'.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
    }

    private function study(string $id): Study
    {
        abort_unless(Str::isUuid($id), 404);

        return Study::query()->findOrFail($id);
    }

    private function observation(string $id): Observation
    {
        abort_unless(Str::isUuid($id), 404);

        return Observation::query()->with('study')->findOrFail($id);
    }

    /** @return array<string, mixed> */
    private function presentSession(ObservationSession $s): array
    {
        return [
            'id' => $s->id, 'study_id' => $s->study_id, 'observer_id' => $s->observer_id,
            'observer' => $s->relationLoaded('observer') ? $s->observer?->name : null,
            'mode' => $s->mode, 'device_label' => $s->device_label, 'client_uuid' => $s->client_uuid, 'status' => $s->status,
            'started_at' => $s->started_at?->toIso8601String(), 'ended_at' => $s->ended_at?->toIso8601String(),
            'observations_count' => $s->observations_count ?? null,
        ];
    }
}
