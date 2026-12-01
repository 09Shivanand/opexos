<?php

namespace App\Modules\Analysis\Services;

use App\Modules\Engagement\Models\Study;
use App\Modules\Process\Http\Controllers\StudyElementController;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The valid observations of a study, loaded once into plain arrays for the calculators.
 *
 * Valid means: status = submitted (superseded and voided rows have another status) and
 * data_quality ≠ excluded. Classifications count when a person made them (human) or the
 * process element supplied them (default); AI suggestions only count after a reviewer
 * accepted them, which records a human classification through a correction.
 *
 * Elements are keyed "node:{id}" or "element:{id}"; study elements promoted into the process
 * map fold into their node so history is not split.
 */
final class StudyDataset
{
    /** @var list<array<string, mixed>> */
    public array $rows = [];

    /** @var array<string, array{key: string, name: string, code: string|null, process_node_id: string|null, study_element_id: string|null, standard_time_ms: int|null, order: int}> */
    public array $elements = [];

    /** Fingerprint of every input (observation ids + versions, classifications, settings). */
    public string $inputHash = '';

    /** @param array<string, mixed> $filters */
    public function __construct(public readonly Study $study, public readonly array $filters = [])
    {
        $this->loadElements();
        $this->loadRows();
    }

    private function loadElements(): void
    {
        $order = 0;
        foreach (StudyElementController::captureList($this->study) as $e) {
            $this->elements[$e['key']] = [
                'key' => $e['key'], 'name' => $e['name'], 'code' => $e['code'],
                'process_node_id' => $e['process_node_id'], 'study_element_id' => $e['study_element_id'],
                'process_map_step_id' => $e['process_map_step_id'] ?? null, 'step_type' => $e['step_type'] ?? null, 'lane' => $e['lane'] ?? null,
                'standard_time_ms' => $e['standard_time_ms'], 'order' => $order++,
            ];
        }
    }

    private function loadRows(): void
    {
        $f = $this->filters;
        $promoted = DB::table('study_elements')->where('study_id', $this->study->id)->whereNotNull('promoted_node_id')->pluck('promoted_node_id', 'id')->all();

        $q = DB::table('observations')
            ->where('study_id', $this->study->id)
            ->where('status', 'submitted')
            ->where('data_quality', '!=', 'excluded')
            ->select(['id', 'process_node_id', 'study_element_id', 'process_map_step_id', 'observer_id', 'operator_id', 'team_id', 'shift_id', 'batch_id', 'equipment_id', 'location_id',
                'cycle_no', 'case_ref', 'started_at', 'ended_at', 'duration_ms', 'performance_rating', 'quantity', 'reject_quantity', 'unit', 'distance_m', 'material', 'data_quality', 'updated_at', 'sampling_slot_id']);

        foreach (['operator_id', 'shift_id', 'batch_id', 'observer_id', 'equipment_id', 'team_id', 'location_id'] as $col) {
            if (! empty($f[$col])) {
                $q->whereIn($col, (array) $f[$col]);
            }
        }
        if (! empty($f['from'])) {
            $q->where('started_at', '>=', CarbonImmutable::parse($f['from'])->startOfDay());
        }
        if (! empty($f['to'])) {
            $q->where('started_at', '<=', CarbonImmutable::parse($f['to'])->endOfDay());
        }
        if (! empty($f['element'])) {
            $keys = (array) $f['element'];
            $q->where(function ($w) use ($keys, $promoted) {
                foreach ($keys as $k) {
                    [$type, $id] = array_pad(explode(':', (string) $k, 2), 2, null);
                    if ($type === 'step') {
                        $w->orWhere('process_map_step_id', $id);
                    } elseif ($type === 'node') {
                        $w->orWhere('process_node_id', $id)->orWhereIn('study_element_id', array_keys($promoted, $id, true));
                    } elseif ($type === 'element') {
                        $w->orWhere('study_element_id', $id);
                    }
                }
            });
        }

        $hash = hash_init('sha256');
        $byId = [];
        foreach ($q->orderBy('started_at')->orderBy('id')->cursor() as $r) {
            $key = match (true) {
                $r->process_map_step_id !== null => 'step:'.$r->process_map_step_id,
                $r->process_node_id !== null => 'node:'.$r->process_node_id,
                isset($promoted[$r->study_element_id]) => 'node:'.$promoted[$r->study_element_id],
                default => 'element:'.$r->study_element_id,
            };
            $byId[$r->id] = [
                'id' => $r->id,
                'element' => $key,
                'observer_id' => $r->observer_id,
                'operator_id' => $r->operator_id,
                'team_id' => $r->team_id,
                'shift_id' => $r->shift_id,
                'batch_id' => $r->batch_id,
                'equipment_id' => $r->equipment_id,
                'location_id' => $r->location_id,
                'cycle_no' => $r->cycle_no !== null ? (int) $r->cycle_no : null,
                'case_ref' => $r->case_ref,
                'started_at' => $r->started_at,
                'ended_at' => $r->ended_at,
                'duration_ms' => (int) $r->duration_ms,
                'rating' => $r->performance_rating !== null ? (int) $r->performance_rating : null,
                'quantity' => $r->quantity !== null ? (float) $r->quantity : null,
                'reject_quantity' => $r->reject_quantity !== null ? (float) $r->reject_quantity : null,
                'unit' => $r->unit,
                'distance_m' => $r->distance_m !== null ? (float) $r->distance_m : null,
                'material' => $r->material,
                'suspect' => $r->data_quality === 'suspect',
                'sampled' => $r->sampling_slot_id !== null,
                'classes' => [],
            ];
            hash_update($hash, $r->id.'|'.$r->updated_at.';');
            if (! isset($this->elements[$key])) {
                // Element removed from scope after capture: keep the data, label it honestly.
                $this->elements[$key] = ['key' => $key, 'name' => 'Element no longer in scope', 'code' => null, 'process_node_id' => str_starts_with($key, 'node:') ? substr($key, 5) : null, 'study_element_id' => str_starts_with($key, 'element:') ? substr($key, 8) : null, 'process_map_step_id' => str_starts_with($key, 'step:') ? substr($key, 5) : null, 'step_type' => null, 'lane' => null, 'standard_time_ms' => null, 'order' => 10_000 + count($this->elements)];
            }
        }

        if ($byId) {
            foreach (array_chunk(array_keys($byId), 5000) as $chunk) {
                $classes = DB::table('observation_classifications as oc')
                    ->join('classification_values as v', 'v.id', '=', 'oc.value_id')
                    ->join('classification_schemes as s', 's.id', '=', 'oc.scheme_id')
                    ->whereIn('oc.observation_id', $chunk)
                    ->whereIn('oc.source', ['human', 'default'])
                    ->orderBy('oc.created_at')
                    ->get(['oc.id', 'oc.observation_id', 'oc.scheme_id', 's.code as scheme', 'oc.value_id', 'v.code', 'v.label', 'v.semantic', 'oc.source']);
                foreach ($classes as $c) {
                    // A human choice replaces the element default for the same scheme.
                    $existing = $byId[$c->observation_id]['classes'][$c->scheme] ?? null;
                    if ($existing !== null && $existing['source'] === 'human' && $c->source === 'default') {
                        continue;
                    }
                    $byId[$c->observation_id]['classes'][$c->scheme] = ['value_id' => $c->value_id, 'code' => $c->code, 'label' => $c->label, 'semantic' => $c->semantic, 'source' => $c->source, 'scheme_id' => $c->scheme_id];
                    hash_update($hash, $c->id.';');
                }
            }
        }

        hash_update($hash, json_encode($this->study->settings ?? []).json_encode(array_map(fn ($e) => [$e['name'], $e['standard_time_ms']], $this->elements)));
        $this->rows = array_values($byId);
        $this->inputHash = hash_final($hash);
    }

    /** @return array<string, list<array<string, mixed>>> element key => rows (in element order) */
    public function byElement(): array
    {
        $out = [];
        foreach ($this->rows as $r) {
            $out[$r['element']][] = $r;
        }
        uksort($out, fn ($a, $b) => $this->elements[$a]['order'] <=> $this->elements[$b]['order']);

        return $out;
    }

    /** @return array<string, mixed> */
    public function elementRef(string $key): array
    {
        $e = $this->elements[$key];

        return ['key' => $key, 'name' => $e['name'], 'code' => $e['code'], 'process_node_id' => $e['process_node_id'], 'study_element_id' => $e['study_element_id'], 'process_map_step_id' => $e['process_map_step_id'] ?? null, 'step_type' => $e['step_type'] ?? null, 'lane' => $e['lane'] ?? null];
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return $this->study->settings[$key] ?? $default;
    }

    /** The classification of a row for a scheme code, or a semantic found in any scheme. */
    public static function classOf(array $row, string $schemeCode): ?array
    {
        return $row['classes'][$schemeCode] ?? null;
    }

    public static function hasSemantic(array $row, array $semantics): ?array
    {
        foreach ($row['classes'] as $c) {
            if ($c['semantic'] !== null && in_array($c['semantic'], $semantics, true)) {
                return $c;
            }
        }

        return null;
    }
}
