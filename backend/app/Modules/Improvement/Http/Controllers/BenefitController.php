<?php

namespace App\Modules\Improvement\Http\Controllers;

use App\Modules\Engagement\Models\Study;
use App\Modules\Files\Services\TenantStorage;
use App\Modules\Improvement\Http\Resources\BenefitResource;
use App\Modules\Improvement\Models\Action;
use App\Modules\Improvement\Models\Benefit;
use App\Support\Exceptions\DomainRuleViolation;
use App\Support\Http\ApiResponse;
use App\Support\Tenancy\TenantRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/** Expected and realised benefits of an action; realised values are verified against evidence. */
final class BenefitController
{
    public function store(Request $request, string $action): JsonResponse
    {
        $a = $this->action($action);
        Gate::authorize('update', $a);
        $data = $request->validate($this->rules(true));
        $this->assertFollowUp($data['follow_up_study_id'] ?? null, $a);
        $benefit = Benefit::create([...$data, 'action_id' => $a->id, 'organization_id' => $a->organization_id, 'created_by' => $request->user()->id]);

        return ApiResponse::created(new BenefitResource($benefit->fresh(['kpi'])), 'Benefit recorded.');
    }

    public function update(Request $request, string $benefit): JsonResponse
    {
        $b = $this->benefit($benefit);
        $a = Action::query()->findOrFail($b->action_id);
        abort_unless(Gate::check('update', $a) || Gate::check('verify', $a) || (in_array($a->status, ['validated', 'closed'], true) && $request->user()->hasPermission('benefits.verify', $a->organization_id)), 403);
        if ($b->verified_at) {
            throw new DomainRuleViolation('A verified benefit cannot be changed.', 'benefit_verified');
        }
        $data = $request->validate($this->rules(false));
        $this->assertFollowUp($data['follow_up_study_id'] ?? null, $a);
        $b->fill($data)->save();

        return ApiResponse::ok(new BenefitResource($b->fresh(['kpi', 'evidenceFile'])), 'Benefit saved.');
    }

    public function evidence(Request $request, string $benefit, TenantStorage $storage): JsonResponse
    {
        $b = $this->benefit($benefit);
        $a = Action::query()->findOrFail($b->action_id);
        abort_unless(Gate::check('update', $a) || Gate::check('transition', $a), 403);
        if ($b->verified_at) {
            throw new DomainRuleViolation('A verified benefit cannot be changed.', 'benefit_verified');
        }
        $request->validate(['file' => ['required', 'file', 'max:51200']]);
        $file = $storage->store($request->file('file'), 'document', $b->evidenceFile);
        $b->forceFill(['evidence_file_id' => $file->id])->save();

        return ApiResponse::ok(new BenefitResource($b->fresh(['kpi', 'evidenceFile'])), 'Evidence attached.');
    }

    public function verify(Request $request, string $benefit): JsonResponse
    {
        $b = $this->benefit($benefit);
        $a = Action::query()->findOrFail($b->action_id);
        abort_unless($request->user()->hasPermission('benefits.verify', $a->organization_id) && Gate::check('view', $a), 403);
        if (! in_array($a->status, ['completed', 'validated', 'closed'], true)) {
            throw new DomainRuleViolation('Benefits are validated once the action is completed.', 'action_not_done');
        }
        if ($b->realised === null) {
            throw new DomainRuleViolation('Record the realised value before verifying.', 'realised_required');
        }
        if (! $b->hasEvidence()) {
            throw new DomainRuleViolation('A realised benefit needs evidence: a note plus an attachment or a follow-up study.', 'evidence_required');
        }
        $b->forceFill(['verified_by' => $request->user()->id, 'verified_at' => now()])->save();

        return ApiResponse::ok(new BenefitResource($b->fresh(['kpi', 'evidenceFile', 'verifier'])), 'Benefit verified.');
    }

    public function destroy(Request $request, string $benefit): JsonResponse
    {
        $b = $this->benefit($benefit);
        Gate::authorize('update', Action::query()->findOrFail($b->action_id));
        if ($b->verified_at) {
            throw new DomainRuleViolation('A verified benefit cannot be deleted.', 'benefit_verified');
        }
        $b->delete();

        return ApiResponse::noContent('Benefit removed.');
    }

    private function assertFollowUp(?string $studyId, Action $action): void
    {
        if ($studyId && Study::query()->whereKey($studyId)->value('organization_id') !== $action->organization_id) {
            throw new DomainRuleViolation('The follow-up study must belong to the same customer.', 'invalid_follow_up');
        }
    }

    /** @return array<string, mixed> */
    private function rules(bool $creating): array
    {
        return [
            'description' => [$creating ? 'required' : 'sometimes', 'string', 'max:500'],
            'kpi_definition_id' => ['sometimes', 'nullable', 'uuid', TenantRule::exists('kpi_definitions')],
            'baseline' => ['sometimes', 'nullable', 'numeric'],
            'target' => ['sometimes', 'nullable', 'numeric'],
            'realised' => ['sometimes', 'nullable', 'numeric'],
            'unit' => ['sometimes', 'nullable', 'string', 'max:30'],
            'currency' => ['sometimes', 'nullable', 'string', 'regex:/^[A-Z]{3}$/'],
            'annual_value' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'period' => ['sometimes', 'nullable', 'string', 'max:60'],
            'evidence_note' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'follow_up_study_id' => ['sometimes', 'nullable', 'uuid', TenantRule::exists('studies')],
        ];
    }

    private function action(string $id): Action
    {
        abort_unless(Str::isUuid($id), 404);

        return Action::query()->findOrFail($id);
    }

    private function benefit(string $id): Benefit
    {
        abort_unless(Str::isUuid($id), 404);

        return Benefit::query()->findOrFail($id);
    }
}
