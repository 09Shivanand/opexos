<?php

namespace App\Modules\Observation\Actions;

use App\Modules\Configuration\Models\ClassificationScheme;
use App\Modules\Configuration\Models\ClassificationValue;
use App\Modules\Configuration\Services\CustomFields;
use App\Modules\Engagement\Models\Study;
use App\Modules\Engagement\Models\StudyElement;
use App\Modules\Identity\Models\User;
use App\Modules\Observation\Models\Observation;
use App\Modules\Observation\Models\ObservationClassification;
use App\Modules\Observation\Models\ObservationSession;
use App\Modules\Observation\Models\SamplingSlot;
use App\Modules\Operations\Models\Operator;
use App\Modules\Operations\Models\Shift;
use App\Modules\Operations\Services\ShiftResolver;
use App\Modules\Process\Http\Controllers\StudyElementController;
use App\Modules\Process\Models\ProcessNode;
use App\Support\Exceptions\DomainRuleViolation;
use App\Support\Tenancy\TenantRule;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Records one observation. Idempotent on client_uuid: replaying the same payload returns the
 * stored row; a different payload under the same id is a conflict. cycle_no is assigned
 * server-side under an advisory lock, so parallel observers never collide.
 */
final class CaptureObservation
{
    /** @var array<string, array<int, string>> */
    private array $captureKeys = [];

    /*
     * Per-instance lookups. One instance serves one request (a batch of up to 200 rows), so
     * these never outlive the tenant that filled them; keys are UUIDs either way.
     */
    /** @var array<string, \Illuminate\Support\Collection<int, Shift>> */
    private array $shiftsByOrg = [];

    /** @var array<string, ClassificationValue|null> */
    private array $values = [];

    /** @var array<string, string|null> */
    private array $nodeDefaults = [];

    /** @var array<string, Observation>|null client_uuid → stored row, when a batch was primed */
    private ?array $known = null;

    /** @var array<string, array<string, mixed>> */
    private array $rulesByStudy = [];

    public function __construct(private readonly CustomFields $customFields) {}

    /**
     * Looks up every client_uuid of a batch in one query, so each item does not have to.
     * Items not found are treated as new; a row that appears in between is caught by the
     * unique index and resolved below.
     *
     * @param  list<mixed>  $uuids
     */
    public function prime(array $uuids): void
    {
        $uuids = array_values(array_filter($uuids, fn ($u) => is_string($u) && \Illuminate\Support\Str::isUuid($u)));
        $this->known = Observation::query()->whereIn('client_uuid', $uuids)->get()->keyBy('client_uuid')->all();
    }

    /** @return array<string, mixed> */
    public static function rules(Study $study): array
    {
        $org = $study->organization_id;

        return [
            'client_uuid' => ['required', 'uuid'],
            'session_id' => ['nullable', 'uuid'],
            'process_node_id' => ['nullable', 'uuid', 'required_without_all:study_element_id,process_map_step_id', 'prohibits:study_element_id,process_map_step_id'],
            'study_element_id' => ['nullable', 'uuid', 'required_without_all:process_node_id,process_map_step_id', 'prohibits:process_map_step_id'],
            'process_map_step_id' => ['nullable', 'uuid', 'required_without_all:process_node_id,study_element_id'],
            'case_ref' => ['nullable', 'string', 'max:80'],
            'location_id' => ['nullable', 'uuid', TenantRule::inOrganization('locations', $org)],
            'distance_m' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'material' => ['nullable', 'string', 'max:160'],
            'operator_id' => ['nullable', 'uuid', TenantRule::inOrganization('operators', $org)],
            'team_id' => ['nullable', 'uuid', TenantRule::inOrganization('teams', $org)],
            'shift_id' => ['nullable', 'uuid', TenantRule::inOrganization('shifts', $org)],
            'batch_id' => ['nullable', 'uuid', TenantRule::inOrganization('batches', $org)],
            'equipment_id' => ['nullable', 'uuid', TenantRule::inOrganization('equipment', $org)],
            'sampling_slot_id' => ['nullable', 'uuid'],
            'started_at' => ['required', 'date'],
            'ended_at' => ['nullable', 'date', 'after_or_equal:started_at'],
            'duration_ms' => ['required', 'integer', 'min:0', 'max:86400000'],
            'performance_rating' => ['nullable', 'integer', 'min:30', 'max:200'],
            'quantity' => ['nullable', 'numeric', 'min:0', 'max:999999999', 'required_with:reject_quantity'],
            'reject_quantity' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'unit' => ['nullable', 'string', 'max:30', 'required_with:quantity'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'tags' => ['nullable', 'array', 'max:20'],
            'tags.*' => ['string', 'max:40'],
            'classifications' => ['nullable', 'array', 'max:20'],
            'classifications.*.scheme_id' => ['required', 'uuid'],
            'classifications.*.value_id' => ['required', 'uuid'],
            'custom_fields' => ['nullable', 'array'],
            'submit' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{observation: Observation, created: bool}
     */
    public function handle(Study $study, User $observer, array $input, bool $withRelations = true): array
    {
        $v = Validator::make($input, $this->rulesByStudy[$study->id] ??= self::rules($study) + $this->customFields->rules('observation', false));
        if ($v->fails()) {
            throw new ValidationException($v);
        }
        $data = $v->validated();
        $submit = (bool) ($data['submit'] ?? false);
        unset($data['submit']);
        $hash = self::payloadHash($data);

        $existing = $this->known !== null
            ? ($this->known[$data['client_uuid']] ?? null)
            : Observation::query()->where('client_uuid', $data['client_uuid'])->first();
        if ($existing) {
            return $this->replay($existing, $study, $hash, $withRelations);
        }

        if (! $study->isOpenForCapture()) {
            throw new DomainRuleViolation('This study is not open for capture.', 'study_closed');
        }

        try {
            return $this->record($study, $observer, $data, $submit, $hash, $withRelations);
        } catch (UniqueConstraintViolationException $e) {
            // The same device retried while the first upload was still in flight.
            $existing = Observation::query()->where('client_uuid', $data['client_uuid'])->first();
            if (! $existing) {
                throw $e;
            }

            return $this->replay($existing, $study, $hash, $withRelations);
        }
    }

    /** @return array{observation: Observation, created: bool} */
    private function replay(Observation $existing, Study $study, string $hash, bool $withRelations): array
    {
        if ($existing->payload_hash !== $hash || $existing->study_id !== $study->id) {
            throw new DomainRuleViolation('A different observation was already recorded under this id.', 'idempotency_conflict');
        }

        return ['observation' => $withRelations ? $existing->load('classifications') : $existing, 'created' => false];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{observation: Observation, created: bool}
     */
    private function record(Study $study, User $observer, array $data, bool $submit, string $hash, bool $withRelations): array
    {
        return DB::transaction(function () use ($study, $observer, $data, $submit, $hash, $withRelations) {
            $this->assertElementInScope($study, $data);
            $session = $this->resolveSession($study, $observer, $data['session_id'] ?? null);
            $classifications = $this->validateClassifications($study, $data['classifications'] ?? []);

            $start = CarbonImmutable::parse($data['started_at']);
            $end = isset($data['ended_at']) ? CarbonImmutable::parse($data['ended_at']) : null;

            [$quality, $qualityReason] = self::checkTiming($study, $start, $end, (int) $data['duration_ms']);

            if (empty($data['team_id']) && ! empty($data['operator_id'])) {
                $data['team_id'] = Operator::query()->whereKey($data['operator_id'])->value('team_id');
            }
            if (empty($data['shift_id'])) {
                $shifts = $this->shiftsByOrg[$study->organization_id] ??= Shift::query()->where('organization_id', $study->organization_id)->get();
                $data['shift_id'] = ShiftResolver::resolve($shifts, $start)?->id;
            }

            $slot = null;
            if (! empty($data['sampling_slot_id'])) {
                $slot = SamplingSlot::query()->lockForUpdate()->find($data['sampling_slot_id']);
                if (! $slot || ! DB::table('sampling_plans')->where('id', $slot->plan_id)->where('study_id', $study->id)->exists()) {
                    throw new DomainRuleViolation('This sampling slot does not belong to the study.', 'invalid_slot');
                }
                if ($slot->observation_id) {
                    throw new DomainRuleViolation('This sampling slot was already captured.', 'slot_taken');
                }
            }

            $cycle = self::nextCycleNo($study->id, $observer->id, $data);

            $observation = Observation::create([
                ...collect($data)->except(['classifications', 'custom_fields'])->all(),
                'custom_fields' => $this->customFields->normalise('observation', $data['custom_fields'] ?? null),
                'tags' => array_values($data['tags'] ?? []),
                'study_id' => $study->id,
                'session_id' => $session?->id,
                'observer_id' => $observer->id,
                'cycle_no' => $cycle,
                'started_at' => $start,
                'ended_at' => $end,
                'payload_hash' => $hash,
                'data_quality' => $quality,
                'data_quality_reason' => $qualityReason,
                'captured_at' => now(),
                'status' => $submit ? 'submitted' : 'draft',
                'submitted_at' => $submit ? now() : null,
            ]);

            $this->storeClassifications($observation, $classifications, $study);
            if ($slot) {
                $slot->update(['observation_id' => $observation->id, 'status' => 'captured']);
            }

            return ['observation' => $withRelations ? $observation->load('classifications') : $observation, 'created' => true];
        });
    }

    /** @param array<string, mixed> $data */
    public static function payloadHash(array $data): string
    {
        $canonical = $data;
        ksort($canonical);
        foreach (['started_at', 'ended_at'] as $t) {
            if (! empty($canonical[$t])) {
                $canonical[$t] = CarbonImmutable::parse($canonical[$t])->utc()->format('Y-m-d\TH:i:s.v\Z');
            }
        }
        if (isset($canonical['classifications'])) {
            $c = $canonical['classifications'];
            usort($c, fn ($a, $b) => strcmp($a['scheme_id'].$a['value_id'], $b['scheme_id'].$b['value_id']));
            $canonical['classifications'] = array_map(fn ($x) => ['scheme_id' => $x['scheme_id'], 'value_id' => $x['value_id']], $c);
        }

        return hash('sha256', json_encode($canonical, JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));
    }

    /**
     * Device (monotonic) duration vs wall-clock: disagreement beyond tolerance flags the row as
     * suspect - field data is never rejected for it.
     *
     * @return array{0: string, 1: string|null}
     */
    public static function checkTiming(Study $study, CarbonImmutable $start, ?CarbonImmutable $end, int $durationMs): array
    {
        if ($end === null) {
            return ['ok', null];
        }
        $tolerance = (float) ($study->settings['timing_tolerance_seconds'] ?? 2) * 1000;
        $wall = (int) round(($end->getTimestampMs() - $start->getTimestampMs()));
        if (abs($wall - $durationMs) > $tolerance) {
            return ['suspect', sprintf('Measured %.1f s on the device but %.1f s between start and end times.', $durationMs / 1000, $wall / 1000)];
        }

        return ['ok', null];
    }

    /** Stable key of what was observed: a process element, a study element or a process-map step. @param array<string, mixed> $data */
    public static function elementKeyOf(array $data): string
    {
        return match (true) {
            ! empty($data['process_map_step_id']) => 'step:'.$data['process_map_step_id'],
            ! empty($data['process_node_id']) => 'node:'.$data['process_node_id'],
            default => 'element:'.$data['study_element_id'],
        };
    }

    /** @param array<string, mixed> $data */
    public static function nextCycleNo(string $studyId, string $observerId, array $data): int
    {
        $elementKey = self::elementKeyOf($data);
        DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["cycle:{$studyId}:{$observerId}:{$elementKey}"]);

        return 1 + (int) Observation::query()
            ->where('study_id', $studyId)->where('observer_id', $observerId)
            ->when(! empty($data['process_node_id']), fn ($q) => $q->where('process_node_id', $data['process_node_id']))
            ->when(! empty($data['study_element_id']), fn ($q) => $q->where('study_element_id', $data['study_element_id']))
            ->when(! empty($data['process_map_step_id']), fn ($q) => $q->where('process_map_step_id', $data['process_map_step_id']))
            ->whereIn('status', ['draft', 'submitted'])
            ->max('cycle_no');
    }

    /** @param array<string, mixed> $data */
    private function assertElementInScope(Study $study, array $data): void
    {
        $keys = $this->captureKeys[$study->id] ??= array_column(StudyElementController::captureList($study), 'key');
        $key = self::elementKeyOf($data);

        if (! in_array($key, $keys, true)) {
            // A promoted study element keeps working for observers still using its old id.
            if (! empty($data['study_element_id']) && StudyElement::query()->where('study_id', $study->id)->whereKey($data['study_element_id'])->exists()) {
                return;
            }
            throw new DomainRuleViolation('This element is not part of the study scope.', 'element_out_of_scope');
        }
    }

    private function resolveSession(Study $study, User $observer, ?string $sessionId): ?ObservationSession
    {
        if (! $sessionId) {
            return null;
        }
        $session = ObservationSession::query()->find($sessionId);
        if (! $session || $session->study_id !== $study->id || $session->observer_id !== $observer->id) {
            throw new DomainRuleViolation('This capture session belongs to someone else or another study.', 'invalid_session');
        }
        if ($session->status !== 'open') {
            throw new DomainRuleViolation('This capture session was already submitted. Start a new one.', 'session_closed');
        }

        return $session;
    }

    /**
     * @param  list<array{scheme_id: string, value_id: string}>  $items
     * @return list<array{scheme: ClassificationScheme, value: ClassificationValue}>
     */
    public function validateClassifications(Study $study, array $items): array
    {
        $out = [];
        $perScheme = [];
        foreach ($items as $item) {
            $value = $this->value($item['value_id']);
            if (! $value || $value->scheme_id !== $item['scheme_id'] || ! $value->active || ! $value->scheme->active || $value->scheme->applies_to !== 'observation') {
                throw new DomainRuleViolation('A classification does not belong to the chosen category list.', 'invalid_classification');
            }
            $perScheme[$value->scheme_id] = ($perScheme[$value->scheme_id] ?? 0) + 1;
            if (! $value->scheme->is_multi && $perScheme[$value->scheme_id] > 1) {
                throw new DomainRuleViolation("Only one “{$value->scheme->name}” value can be chosen.", 'single_value_scheme');
            }
            $out[] = ['scheme' => $value->scheme, 'value' => $value];
        }

        return $out;
    }

    private function value(string $id): ?ClassificationValue
    {
        return array_key_exists($id, $this->values) ? $this->values[$id] : ($this->values[$id] = ClassificationValue::query()->with('scheme')->find($id));
    }

    /** @param list<array{scheme: ClassificationScheme, value: ClassificationValue}> $classifications */
    public function storeClassifications(Observation $observation, array $classifications, Study $study, string $source = 'human'): void
    {
        $schemes = [];
        foreach ($classifications as $c) {
            self::classify($observation, $c['scheme']->id, $c['value']->id, $source);
            $schemes[$c['scheme']->code] = true;
        }

        // Value class defaults from the process element when the observer did not choose one.
        // The study's configured value scheme wins; otherwise the default's own value-class scheme.
        if (! isset($schemes[ClassificationScheme::VALUE_CLASS]) && $observation->process_node_id) {
            $default = array_key_exists($observation->process_node_id, $this->nodeDefaults)
                ? $this->nodeDefaults[$observation->process_node_id]
                : ($this->nodeDefaults[$observation->process_node_id] = ProcessNode::query()->whereKey($observation->process_node_id)->value('default_value_class_value_id'));
            $value = $default ? $this->value($default) : null;
            $configured = $study->settings['schemes']['value_class'] ?? null;
            if ($value && $value->scheme?->code === ClassificationScheme::VALUE_CLASS && (! $configured || $configured === $value->scheme_id)) {
                self::classify($observation, $value->scheme_id, $value->id, 'default');
            }
        }
    }

    /** The observation travels with the row, so listeners need not read it back. */
    private static function classify(Observation $observation, string $schemeId, string $valueId, string $source): void
    {
        $c = new ObservationClassification(['observation_id' => $observation->id, 'scheme_id' => $schemeId, 'value_id' => $valueId, 'source' => $source]);
        $c->setRelation('observation', $observation)->save();
    }
}
