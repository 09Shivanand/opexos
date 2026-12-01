<?php

namespace App\Modules\Observation\Actions;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Engagement\Models\Study;
use App\Modules\Identity\Models\User;
use App\Modules\Observation\Models\Observation;
use App\Modules\Observation\Models\ObservationClassification;
use App\Modules\Observation\Models\ObservationSession;
use App\Support\Exceptions\DomainRuleViolation;
use App\Support\Tenancy\TenantRule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Everything that changes an observation after capture:
 *  - drafts are edited in place by their observer;
 *  - submitted observations are corrected by a new, superseding row with a mandatory reason;
 *  - reviewers void observations or change their data-quality flag.
 */
final class ReviseObservation
{
    public function __construct(
        private readonly CaptureObservation $capture,
        private readonly AuditLogger $audit,
    ) {}

    /** Fields that may be changed on a draft or through a correction. */
    public const EDITABLE = ['process_node_id', 'study_element_id', 'process_map_step_id', 'case_ref', 'operator_id', 'team_id', 'shift_id', 'batch_id', 'equipment_id', 'location_id', 'started_at', 'ended_at', 'duration_ms', 'performance_rating', 'quantity', 'reject_quantity', 'unit', 'distance_m', 'material', 'notes', 'tags'];

    /** @return array<string, mixed> */
    private function rules(Study $study): array
    {
        $org = $study->organization_id;

        return [
            'process_node_id' => ['sometimes', 'nullable', 'uuid'],
            'study_element_id' => ['sometimes', 'nullable', 'uuid'],
            'operator_id' => ['sometimes', 'nullable', 'uuid', TenantRule::inOrganization('operators', $org)],
            'team_id' => ['sometimes', 'nullable', 'uuid', TenantRule::inOrganization('teams', $org)],
            'shift_id' => ['sometimes', 'nullable', 'uuid', TenantRule::inOrganization('shifts', $org)],
            'batch_id' => ['sometimes', 'nullable', 'uuid', TenantRule::inOrganization('batches', $org)],
            'equipment_id' => ['sometimes', 'nullable', 'uuid', TenantRule::inOrganization('equipment', $org)],
            'location_id' => ['sometimes', 'nullable', 'uuid', TenantRule::inOrganization('locations', $org)],
            'process_map_step_id' => ['sometimes', 'nullable', 'uuid'],
            'case_ref' => ['sometimes', 'nullable', 'string', 'max:80'],
            'distance_m' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100000'],
            'reject_quantity' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:999999999'],
            'material' => ['sometimes', 'nullable', 'string', 'max:160'],
            'started_at' => ['sometimes', 'date'],
            'ended_at' => ['sometimes', 'nullable', 'date'],
            'duration_ms' => ['sometimes', 'integer', 'min:0', 'max:86400000'],
            'performance_rating' => ['sometimes', 'nullable', 'integer', 'min:30', 'max:200'],
            'quantity' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'unit' => ['sometimes', 'nullable', 'string', 'max:30'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'tags' => ['sometimes', 'array', 'max:20'],
            'tags.*' => ['string', 'max:40'],
            'classifications' => ['sometimes', 'array', 'max:20'],
            'classifications.*.scheme_id' => ['required', 'uuid'],
            'classifications.*.value_id' => ['required', 'uuid'],
        ];
    }

    /** @param array<string, mixed> $input */
    public function editDraft(Observation $observation, User $actor, array $input): Observation
    {
        if ($observation->status !== 'draft') {
            throw new DomainRuleViolation('Submitted observations are corrected, not edited.', 'not_a_draft');
        }
        if ($observation->observer_id !== $actor->id) {
            throw new DomainRuleViolation('Only the observer can edit their own drafts.', 'not_your_draft');
        }
        $study = $observation->study;
        $data = $this->validate($study, $input);

        return DB::transaction(function () use ($observation, $study, $data) {
            $classifications = array_key_exists('classifications', $data) ? $this->capture->validateClassifications($study, $data['classifications']) : null;
            $observation->fill(collect($data)->only(self::EDITABLE)->all());
            $this->recheckQuality($study, $observation);
            $observation->save();
            if ($classifications !== null) {
                $observation->classifications()->delete();
                $this->capture->storeClassifications($observation, $classifications, $study);
            }

            return $observation->fresh('classifications');
        });
    }

    /** @param array<string, mixed> $input */
    public function correct(Observation $original, User $actor, array $input, string $reason): Observation
    {
        if ($original->status !== 'submitted') {
            throw new DomainRuleViolation('Only current submitted observations can be corrected.', 'not_correctable');
        }
        $study = $original->study;
        $data = $this->validate($study, $input);
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => ['Say why the observation is being corrected.']]);
        }

        return DB::transaction(function () use ($original, $study, $data, $reason, $actor) {
            $original = Observation::query()->lockForUpdate()->findOrFail($original->id);
            if ($original->status !== 'submitted') {
                throw new DomainRuleViolation('This observation was corrected or voided meanwhile.', 'not_correctable');
            }

            $carry = collect($original->getAttributes())->only([...self::EDITABLE, 'study_id', 'session_id', 'observer_id', 'cycle_no', 'sampling_slot_id', 'custom_fields', 'captured_at'])->all();
            $new = new Observation([...$carry, ...collect($data)->only(self::EDITABLE)->all()]);
            if (isset($data['process_node_id']) || isset($data['study_element_id']) || isset($data['process_map_step_id'])) {
                $new->process_node_id = $data['process_node_id'] ?? null;
                $new->study_element_id = $data['study_element_id'] ?? null;
                $new->process_map_step_id = $data['process_map_step_id'] ?? null;
            }
            $new->tags = $data['tags'] ?? $original->tags;
            $new->custom_fields = $original->custom_fields;
            $new->client_uuid = (string) Str::uuid7();
            $new->payload_hash = hash('sha256', 'correction:'.$original->id.':'.$new->client_uuid);
            $new->supersedes_id = $original->id;
            $new->correction_reason = $reason;
            $new->status = 'submitted';
            $new->submitted_at = now();
            $this->recheckQuality($study, $new);

            $original->forceFill(['status' => 'superseded'])->save();
            $new->save();

            $classifications = array_key_exists('classifications', $data)
                ? $this->capture->validateClassifications($study, $data['classifications'])
                : $original->classifications()->whereIn('source', ['human', 'default'])->with(['scheme', 'value'])->get()
                    ->map(fn (ObservationClassification $c) => ['scheme' => $c->scheme, 'value' => $c->value])->all();
            $this->capture->storeClassifications($new, $classifications, $study);

            $changes = array_keys(array_diff_assoc(
                array_map('json_encode', collect($new->getAttributes())->only(self::EDITABLE)->all()),
                array_map('json_encode', collect($original->getAttributes())->only(self::EDITABLE)->all()),
            ));
            $this->audit->record('observation.corrected', $study, null, ['observation_id' => $new->id, 'supersedes_id' => $original->id, 'changed' => $changes], ['reason' => $reason, 'by' => $actor->id]);

            return $new->load('classifications');
        });
    }

    public function void(Observation $observation, User $actor, string $reason): Observation
    {
        if ($observation->status !== 'submitted') {
            throw new DomainRuleViolation('Only current submitted observations can be voided.', 'not_voidable');
        }

        return DB::transaction(function () use ($observation, $actor, $reason) {
            $observation->forceFill(['status' => 'voided', 'voided_reason' => $reason, 'voided_by' => $actor->id])->save();
            $this->audit->record('observation.voided', $observation->study, null, ['observation_id' => $observation->id], ['reason' => $reason]);

            return $observation;
        });
    }

    public function setQuality(Observation $observation, string $quality, ?string $reason): Observation
    {
        if (in_array($observation->status, ['superseded', 'voided'], true)) {
            throw new DomainRuleViolation('This observation is no longer current.', 'not_current');
        }
        $old = $observation->data_quality;
        $observation->forceFill(['data_quality' => $quality, 'data_quality_reason' => $reason])->save();
        $this->audit->record('observation.quality_changed', $observation->study, ['data_quality' => $old], ['data_quality' => $quality, 'observation_id' => $observation->id], ['reason' => $reason]);

        return $observation;
    }

    public function submitSession(ObservationSession $session, User $actor): ObservationSession
    {
        if ($session->observer_id !== $actor->id) {
            throw new DomainRuleViolation('Only the observer can submit their session.', 'not_your_session');
        }
        if ($session->status !== 'open') {
            throw new DomainRuleViolation('This session was already submitted.', 'session_closed');
        }

        return DB::transaction(function () use ($session) {
            $count = Observation::query()->where('session_id', $session->id)->where('status', 'draft')
                ->update(['status' => 'submitted', 'submitted_at' => now()]);
            $session->update(['status' => 'submitted', 'ended_at' => $session->ended_at ?? now()]);
            $this->audit->record('observation_session.submitted', $session, null, ['observations' => $count]);

            return $session;
        });
    }

    /** @param array<string, mixed> $input @return array<string, mixed> */
    private function validate(Study $study, array $input): array
    {
        $v = Validator::make($input, $this->rules($study));
        if ($v->fails()) {
            throw new ValidationException($v);
        }

        return $v->validated();
    }

    private function recheckQuality(Study $study, Observation $o): void
    {
        if ($o->data_quality === 'excluded') {
            return;
        }
        [$quality, $reason] = CaptureObservation::checkTiming($study, CarbonImmutable::parse($o->started_at), $o->ended_at ? CarbonImmutable::parse($o->ended_at) : null, (int) $o->duration_ms);
        $o->data_quality = $quality;
        $o->data_quality_reason = $reason;
    }
}
