<?php

namespace App\Modules\Reporting\Sections;

use App\Modules\Reporting\Document\ReportContext;

/** Process Study: lead-time breakdown, handoffs, rework and the steps that take the time. */
final class ProcessFlowSection extends Section
{
    public function type(): string
    {
        return 'process_flow';
    }

    public function title(ReportContext $c): string
    {
        return 'Process flow analysis';
    }

    protected function blocks(ReportContext $c): ?array
    {
        $p = $c->analysis('process');
        if (! $p || ! ($p['applicable'] ?? false) || $p['cases'] === 0) {
            return null;
        }
        $b = $p['breakdown'];

        return [
            self::facts([
                ['Cases observed', (string) $p['cases']],
                ['Average lead time', self::secs($p['lead_time_s']['mean'])],
                ['Median lead time', self::secs($p['lead_time_s']['median'])],
                ['Average processing time', self::secs($p['processing_time_s']['mean'])],
                ['Average waiting time', self::secs($p['waiting_time_s']['mean'])],
                ['Process efficiency', self::pct($p['efficiency'])],
                ['Handoffs per case', $p['handoffs']['mean'] !== null ? number_format($p['handoffs']['mean'], 1) : null],
                ['Rework per case', $p['rework']['mean'] !== null ? number_format($p['rework']['mean'], 2) : null],
            ]),
            self::chart('stacked', 'Where does the lead time go?', ['labels' => ['All cases'], 'percent' => true, 'series' => [
                ['name' => 'Processing', 'key' => 'va', 'values' => [self::share($b['processing_s'], $b)]],
                ['name' => 'Waiting steps', 'key' => 'bva', 'values' => [self::share($b['wait_steps_s'], $b)]],
                ['name' => 'Untracked gaps', 'key' => 'nva', 'values' => [self::share($b['untracked_gaps_s'], $b)]],
            ]]),
            self::chart('pareto', 'Which steps take the time?', [
                'labels' => array_map(fn ($s) => $s['element']['code'] ?: $s['element']['name'], $p['steps']),
                'values' => array_column($p['steps'], 'mean_s'),
                'cumulative' => self::cumulative(array_column($p['steps'], 'mean_s')),
                'unit' => 's',
            ]),
            self::table([['step', 'Step'], ['lane', 'Lane'], ['type', 'Type'], ['n', 'n', 'integer'], ['mean', 'Mean (s)', 'number:1'], ['median', 'Median (s)', 'number:1'], ['share', 'Share of lead time', 'percent:1']],
                array_map(fn ($s) => [trim(($s['element']['code'] ?? '').' '.$s['element']['name']), $s['element']['lane'] ?? '–', ucfirst((string) ($s['element']['step_type'] ?? '')), $s['n'], $s['mean_s'], $s['median_s'], $s['share_of_lead_time']], $p['steps'])),
            self::table([['lane', 'Lane'], ['time', 'Time (s)', 'number:1'], ['share', 'Share', 'percent:1']], array_map(fn ($l) => [$l['lane'], $l['time_s'], $l['share']], $p['lanes']), 'Time spent in each swimlane.'),
        ];
    }

    private static function share(float $x, array $b): float
    {
        $t = array_sum($b);

        return $t > 0 ? $x / $t : 0;
    }

    /** @return list<float> */
    private static function cumulative(array $values): array
    {
        $t = array_sum($values) ?: 1;
        $c = 0;

        return array_map(function ($v) use (&$c, $t) {
            $c += $v / $t;

            return round($c, 4);
        }, $values);
    }
}
