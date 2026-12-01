<?php

namespace App\Modules\Reporting\Sections;

use App\Modules\Reporting\Document\ReportContext;

/** OEE: availability, performance, quality, the six big losses, stop reasons and reliability. */
final class OeeSection extends Section
{
    private const STATE = ['running' => 'Running', 'minor_stop' => 'Minor stop', 'breakdown' => 'Breakdown', 'setup' => 'Setup / changeover', 'planned_stop' => 'Planned stop', 'no_demand' => 'No demand', 'unclassified' => 'No state recorded'];

    public function type(): string
    {
        return 'oee_analysis';
    }

    public function title(ReportContext $c): string
    {
        return 'Overall equipment effectiveness';
    }

    protected function blocks(ReportContext $c): ?array
    {
        $a = $c->analysis('oee');
        if (! $a || ! ($a['applicable'] ?? false) || $a['observed_s'] <= 0) {
            return null;
        }
        $rel = $a['reliability'];
        $unit = $a['unit'] ?: 'units';

        $blocks = [
            self::facts([
                ['OEE', $a['oee'] !== null ? self::pct($a['oee']).' (target '.self::pct($a['target'], 0).')' : 'Needs the ideal cycle time and counts'],
                ['Availability', self::pct($a['availability'])],
                ['Performance', self::pct($a['performance'])],
                ['Quality', self::pct($a['quality'])],
                ['TEEP', $a['teep'] !== null ? self::pct($a['teep']) : null],
                ['Observed time', self::secs($a['observed_s'])],
                ['Planned production time', self::secs($a['planned_production_s'])],
                ['Run time', self::secs($a['run_s'])],
                ['Ideal cycle time', $a['ideal_cycle_s'] !== null ? number_format($a['ideal_cycle_s'], 2).' s per '.rtrim($unit, 's') : null],
                ['Good / rejected', number_format($a['units']['good']).' / '.number_format($a['units']['reject']).' '.$unit],
                ['Breakdowns', (string) $rel['breakdowns']],
                ['MTTR / MTBF', $rel['breakdowns'] ? self::secs($rel['mttr_s']).' / '.self::secs($rel['mtbf_s']) : null],
            ]),
        ];

        if ($l = $a['losses']) {
            $blocks[] = self::chart('waterfall', 'Where does the time go? (six big losses)', ['unit' => 's', 'steps' => [
                ['label' => 'Observed time', 'kind' => 'total', 'value' => $a['observed_s']],
                ['label' => 'Planned stops and no demand', 'kind' => 'loss', 'value' => $l['planned_stops_s']],
                ['label' => 'Planned production time', 'kind' => 'total', 'value' => $a['planned_production_s']],
                ['label' => 'Breakdowns', 'kind' => 'loss', 'value' => $l['breakdowns_s']],
                ['label' => 'Setups and changeovers', 'kind' => 'loss', 'value' => $l['setups_s']],
                ['label' => 'Run time', 'kind' => 'total', 'value' => $a['run_s']],
                ['label' => 'Minor stops', 'kind' => 'loss', 'value' => $l['minor_stops_s']],
                ['label' => 'Reduced speed', 'kind' => 'loss', 'value' => $l['reduced_speed_s']],
                ['label' => 'Defects (ideal time of rejects)', 'kind' => 'loss', 'value' => $l['defects_s']],
                ['label' => 'Fully productive time', 'kind' => 'total', 'value' => $l['fully_productive_s']],
            ]]);
        }

        $states = array_filter($a['state_seconds'], fn ($v) => $v > 0);
        arsort($states);
        $blocks[] = self::table([['state', 'State'], ['time', 'Time (s)', 'number:0'], ['share', 'Share of observed time', 'percent:1']],
            array_map(fn ($k, $v) => [self::STATE[$k] ?? $k, $v, $a['observed_s'] > 0 ? $v / $a['observed_s'] : null], array_keys($states), array_values($states)));

        if ($a['stop_reasons'] !== []) {
            $top = array_slice($a['stop_reasons'], 0, 10);
            $blocks[] = self::chart('pareto', 'Which stops cost the most time?', [
                'labels' => array_map(fn ($r) => $r['label'].' ('.strtolower(self::STATE[$r['state']]).')', $top),
                'values' => array_column($top, 'time_s'), 'cumulative' => array_column($top, 'cumulative_share'), 'unit' => 's',
            ]);
        }

        if (count($a['by_equipment']) > 1) {
            $blocks[] = self::table([['eq', 'Equipment'], ['a', 'Availability', 'percent:1'], ['p', 'Performance', 'percent:1'], ['q', 'Quality', 'percent:1'], ['oee', 'OEE', 'percent:1']],
                array_map(fn ($g) => [$g['label'], $g['availability'], $g['performance'], $g['quality'], $g['oee']], $a['by_equipment']), 'OEE per equipment.');
        }
        if (count($a['by_shift']) > 1) {
            $blocks[] = self::table([['shift', 'Shift'], ['a', 'Availability', 'percent:1'], ['p', 'Performance', 'percent:1'], ['q', 'Quality', 'percent:1'], ['oee', 'OEE', 'percent:1']],
                array_map(fn ($g) => [$g['label'], $g['availability'], $g['performance'], $g['quality'], $g['oee']], $a['by_shift']), 'OEE per shift.');
        }
        foreach ($a['notes'] as $n) {
            $blocks[] = self::note($n);
        }

        return $blocks;
    }
}
