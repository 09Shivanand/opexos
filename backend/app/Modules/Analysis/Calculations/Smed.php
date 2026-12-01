<?php

namespace App\Modules\Analysis\Calculations;

/**
 * SMED (Single-Minute Exchange of Die) — pure calculation.
 *
 * A changeover is the work between the last good part of one run and the first good part of
 * the next. Work done while the machine is stopped is INTERNAL; work that can be done while it
 * still runs is EXTERNAL. The machine is down for the internal time only, so SMED reduces
 * internal time: convert internal work to external, eliminate it, or make it shorter.
 *
 * Input element: key, code, name, per_changeover_s (average time per changeover), type
 * (internal | external | null = not classified yet), action (keep | externalize | eliminate |
 * reduce), reduction_pct (for reduce). Unclassified work is counted as internal — the machine
 * is assumed stopped until someone shows otherwise — and listed so it gets classified.
 */
final class Smed
{
    public const TYPES = ['internal', 'external'];

    public const ACTIONS = ['keep', 'externalize', 'eliminate', 'reduce'];

    /**
     * @param  list<array{key: string, code: ?string, name: string, per_changeover_s: float, type: ?string, action?: ?string, reduction_pct?: float|int|null}>  $elements
     * @return array{elements: list<array<string, mixed>>, current: array{internal_s: float, external_s: float, total_s: float}, proposed: array{internal_s: float, external_s: float, total_s: float}, internal_reduction_s: float, internal_reduction_share: ?float, by_action: array<string, float>, unclassified: list<string>}
     */
    public static function compute(array $elements): array
    {
        $out = [];
        $cur = ['internal_s' => 0.0, 'external_s' => 0.0];
        $prop = ['internal_s' => 0.0, 'external_s' => 0.0];
        $byAction = ['externalize' => 0.0, 'eliminate' => 0.0, 'reduce' => 0.0];
        $unclassified = [];

        foreach ($elements as $e) {
            $t = max(0.0, (float) $e['per_changeover_s']);
            $type = in_array($e['type'] ?? null, self::TYPES, true) ? $e['type'] : null;
            if ($type === null) {
                $unclassified[] = $e['key'];
            }
            $currentSide = $type ?? 'internal';
            $action = in_array($e['action'] ?? null, self::ACTIONS, true) ? $e['action'] : 'keep';
            if ($action === 'externalize' && $currentSide === 'external') {
                $action = 'keep';   // already external
            }
            $pct = $action === 'reduce' ? max(0.0, min(100.0, (float) ($e['reduction_pct'] ?? 0))) : 0.0;

            [$pInternal, $pExternal] = match ($action) {
                'externalize' => [0.0, $t],
                'eliminate' => [0.0, 0.0],
                'reduce' => $currentSide === 'internal' ? [$t * (1 - $pct / 100), 0.0] : [0.0, $t * (1 - $pct / 100)],
                default => $currentSide === 'internal' ? [$t, 0.0] : [0.0, $t],
            };
            $cInternal = $currentSide === 'internal' ? $t : 0.0;
            $cur['internal_s'] += $cInternal;
            $cur['external_s'] += $currentSide === 'external' ? $t : 0.0;
            $prop['internal_s'] += $pInternal;
            $prop['external_s'] += $pExternal;
            if ($action !== 'keep') {
                $byAction[$action] += $cInternal - $pInternal;
            }

            $out[] = [
                'key' => $e['key'], 'code' => $e['code'], 'name' => $e['name'],
                'per_changeover_s' => round($t, 2),
                'type' => $type, 'counted_as' => $currentSide, 'action' => $action, 'reduction_pct' => $action === 'reduce' ? $pct : null,
                'current_internal_s' => round($cInternal, 2),
                'proposed_internal_s' => round($pInternal, 2),
                'proposed_external_s' => round($pExternal, 2),
                'internal_saving_s' => round($cInternal - $pInternal, 2),
            ];
        }

        $reduction = $cur['internal_s'] - $prop['internal_s'];
        $round = fn (array $x) => ['internal_s' => round($x['internal_s'], 2), 'external_s' => round($x['external_s'], 2), 'total_s' => round($x['internal_s'] + $x['external_s'], 2)];

        return [
            'elements' => $out,
            'current' => $round($cur),
            'proposed' => $round($prop),
            'internal_reduction_s' => round($reduction, 2),
            'internal_reduction_share' => $cur['internal_s'] > 0 ? round($reduction / $cur['internal_s'], 4) : null,
            'by_action' => array_map(fn ($v) => round($v, 2), $byAction),
            'unclassified' => $unclassified,
        ];
    }

    /**
     * Machine time freed and its value per year.
     *
     * @return array{changeovers_per_year: ?float, hours_freed_per_year: ?float, value_per_year: ?float}
     */
    public static function annual(float $internalReductionS, ?float $changeoversPerYear, ?float $downtimeCostPerHour): array
    {
        if (! $changeoversPerYear) {
            return ['changeovers_per_year' => null, 'hours_freed_per_year' => null, 'value_per_year' => null];
        }
        $hours = $internalReductionS * $changeoversPerYear / 3600;

        return [
            'changeovers_per_year' => $changeoversPerYear,
            'hours_freed_per_year' => round($hours, 1),
            'value_per_year' => $downtimeCostPerHour ? round($hours * $downtimeCostPerHour, 2) : null,
        ];
    }
}
