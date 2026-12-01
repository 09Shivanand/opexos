<?php

namespace App\Modules\Process\Services;

use App\Modules\Process\Models\ProcessMap;
use App\Modules\Process\Models\ProcessMapFlow;
use App\Modules\Process\Models\ProcessMapLane;
use App\Modules\Process\Models\ProcessMapStep;
use App\Support\Exceptions\DomainRuleViolation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Saves a whole process map (lanes, steps, flows) in one transaction and checks it makes
 * sense as a flow: one start, at least one end, decisions branch, every step reachable.
 * Steps that already have observations cannot be removed or change type.
 */
final class ProcessMapGraph
{
    /** @return array<string, mixed> */
    public static function toArray(ProcessMap $map): array
    {
        $map->loadMissing(['lanes', 'steps', 'flows']);

        return [
            'id' => $map->id, 'organization_id' => $map->organization_id, 'study_id' => $map->study_id, 'process_node_id' => $map->process_node_id,
            'name' => $map->name, 'description' => $map->description, 'version' => $map->version, 'status' => $map->status,
            'lanes' => $map->lanes->map(fn ($l) => ['id' => $l->id, 'key' => $l->id, 'name' => $l->name, 'kind' => $l->kind, 'sort_order' => $l->sort_order])->values(),
            'steps' => $map->steps->map(fn ($s) => [
                'id' => $s->id, 'key' => $s->id, 'lane_id' => $s->lane_id, 'lane' => $s->lane_id, 'type' => $s->type, 'code' => $s->code, 'name' => $s->name, 'description' => $s->description,
                'process_node_id' => $s->process_node_id, 'value_class_value_id' => $s->value_class_value_id, 'planned_duration_s' => $s->planned_duration_s,
                'sort_order' => $s->sort_order, 'x' => $s->x, 'y' => $s->y, 'timed' => in_array($s->type, ProcessMapStep::TIMED, true),
            ])->values(),
            'flows' => $map->flows->map(fn ($f) => ['id' => $f->id, 'from' => $f->from_step_id, 'to' => $f->to_step_id, 'from_step_id' => $f->from_step_id, 'to_step_id' => $f->to_step_id, 'label' => $f->label, 'kind' => $f->kind])->values(),
            'updated_at' => $map->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array{lanes: list<array<string, mixed>>, steps: list<array<string, mixed>>, flows: list<array<string, mixed>>}  $graph
     *         Items reference each other by "key" (an existing id or a client key).
     */
    public function save(ProcessMap $map, array $graph): ProcessMap
    {
        $steps = $graph['steps'];
        $keys = array_column($steps, 'key');
        if (count($keys) !== count(array_unique($keys))) {
            throw ValidationException::withMessages(['steps' => ['Each step needs a unique key.']]);
        }
        $types = array_count_values(array_column($steps, 'type'));
        if (($types['start'] ?? 0) !== 1) {
            throw new DomainRuleViolation('A process map has exactly one start.', 'map_start');
        }
        if (($types['end'] ?? 0) < 1) {
            throw new DomainRuleViolation('A process map needs at least one end.', 'map_end');
        }
        $byKey = array_column($steps, null, 'key');
        $out = [];
        $in = [];
        foreach ($graph['flows'] as $f) {
            if (! isset($byKey[$f['from']], $byKey[$f['to']])) {
                throw new DomainRuleViolation('A flow connects a step that is not on the map.', 'map_flow');
            }
            if ($f['from'] === $f['to']) {
                throw new DomainRuleViolation('A step cannot flow into itself; use a loop step.', 'map_flow');
            }
            $out[$f['from']][] = $f['to'];
            $in[$f['to']][] = $f['from'];
        }
        foreach ($steps as $s) {
            if ($s['type'] === 'end' && ! empty($out[$s['key']])) {
                throw new DomainRuleViolation("“{$s['name']}” is an end and cannot flow onwards.", 'map_end_outgoing');
            }
            if ($s['type'] === 'start' && ! empty($in[$s['key']])) {
                throw new DomainRuleViolation('Nothing can flow into the start.', 'map_start_incoming');
            }
            if ($s['type'] === 'decision' && count(array_unique($out[$s['key']] ?? [])) < 2) {
                throw new DomainRuleViolation("Decision “{$s['name']}” needs at least two outgoing flows.", 'map_decision');
            }
        }
        // Every step must be reachable from the start.
        $start = array_values(array_filter($steps, fn ($s) => $s['type'] === 'start'))[0]['key'];
        $seen = [$start => true];
        $queue = [$start];
        while ($queue) {
            foreach ($out[array_shift($queue)] ?? [] as $next) {
                if (! isset($seen[$next])) {
                    $seen[$next] = true;
                    $queue[] = $next;
                }
            }
        }
        $orphans = array_diff($keys, array_keys($seen));
        if ($orphans) {
            throw new DomainRuleViolation('Not reachable from the start: '.implode(', ', array_map(fn ($k) => $byKey[$k]['name'], $orphans)).'.', 'map_unreachable');
        }

        return DB::transaction(function () use ($map, $graph, $steps) {
            $observed = DB::table('observations')->whereIn('process_map_step_id', ProcessMapStep::query()->where('process_map_id', $map->id)->select('id'))
                ->distinct()->pluck('process_map_step_id')->all();

            // Lanes
            $laneIds = [];
            foreach ($graph['lanes'] as $i => $l) {
                $lane = (Str::isUuid($l['key']) ? ProcessMapLane::query()->where('process_map_id', $map->id)->find($l['key']) : null) ?? new ProcessMapLane(['process_map_id' => $map->id]);
                $lane->fill(['name' => $l['name'], 'kind' => $l['kind'] ?? 'department', 'sort_order' => $i])->save();
                $laneIds[$l['key']] = $lane->id;
            }

            // Steps
            $stepIds = [];
            foreach ($steps as $i => $s) {
                $step = Str::isUuid($s['key']) ? ProcessMapStep::query()->where('process_map_id', $map->id)->find($s['key']) : null;
                if ($step && in_array($step->id, $observed, true) && $step->type !== $s['type']) {
                    throw new DomainRuleViolation("“{$step->name}” has observations; its type cannot change.", 'step_in_use');
                }
                $step ??= new ProcessMapStep(['process_map_id' => $map->id]);
                $step->fill([
                    'lane_id' => isset($s['lane']) ? ($laneIds[$s['lane']] ?? throw new DomainRuleViolation('A step refers to a lane that is not on the map.', 'map_lane')) : null,
                    'type' => $s['type'], 'code' => $s['code'] ?? null, 'name' => $s['name'], 'description' => $s['description'] ?? null,
                    'process_node_id' => $s['process_node_id'] ?? null, 'value_class_value_id' => $s['value_class_value_id'] ?? null,
                    'planned_duration_s' => $s['planned_duration_s'] ?? null, 'sort_order' => $i, 'x' => $s['x'] ?? 0, 'y' => $s['y'] ?? 0,
                ])->save();
                $stepIds[$s['key']] = $step->id;
            }
            $removed = ProcessMapStep::query()->where('process_map_id', $map->id)->whereNotIn('id', array_values($stepIds))->get();
            foreach ($removed as $r) {
                if (in_array($r->id, $observed, true)) {
                    throw new DomainRuleViolation("“{$r->name}” has observations and cannot be removed.", 'step_in_use');
                }
            }

            ProcessMapFlow::query()->where('process_map_id', $map->id)->delete();
            foreach ($graph['flows'] as $f) {
                ProcessMapFlow::create(['process_map_id' => $map->id, 'from_step_id' => $stepIds[$f['from']], 'to_step_id' => $stepIds[$f['to']], 'label' => $f['label'] ?? null, 'kind' => $f['kind'] ?? 'normal']);
            }
            $removed->each->delete();
            ProcessMapLane::query()->where('process_map_id', $map->id)->whereNotIn('id', array_values($laneIds))->delete();

            $map->forceFill(['version' => $map->version + ($map->status === 'published' ? 1 : 0)])->save();

            return $map->fresh(['lanes', 'steps', 'flows']);
        });
    }
}
