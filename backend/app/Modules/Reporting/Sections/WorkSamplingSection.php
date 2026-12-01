<?php

namespace App\Modules\Reporting\Sections;

use App\Modules\Reporting\Document\ReportContext;

final class WorkSamplingSection extends Section
{
    public function type(): string
    {
        return 'work_sampling';
    }

    public function title(ReportContext $c): string
    {
        return 'Work sampling';
    }

    protected function blocks(ReportContext $c): ?array
    {
        $s = $c->analysis('sampling');
        if (! $s || $s['samples'] === 0) {
            return null;
        }
        $rows = array_map(fn ($x) => [$x['label'], $x['count'], $x['proportion'], $x['ci_low'], $x['ci_high']], $s['categories']);

        return [
            self::chart('bar', 'How is the time spent, and how sure are we?', [
                'labels' => array_column($s['categories'], 'label'), 'values' => array_map(fn ($x) => $x['proportion'] * 100, $s['categories']),
                'low' => array_map(fn ($x) => $x['ci_low'] * 100, $s['categories']), 'high' => array_map(fn ($x) => $x['ci_high'] * 100, $s['categories']), 'unit' => '%',
            ]),
            self::facts([
                ['Samples', (string) $s['samples']],
                ['Working share', $s['working_share'] ? self::pct($s['working_share']['p']).' ('.self::pct($s['working_share']['ci_low']).' – '.self::pct($s['working_share']['ci_high']).')' : null],
                ['Samples needed for ±'.number_format($s['absolute_error'] * 100, 1).' points', (string) $s['required_n']],
                ['Planned slots missed', (string) $s['slots']['missed']],
            ]),
            self::table([['cat', 'Category'], ['n', 'Samples', 'integer'], ['p', 'Proportion', 'percent:1'], ['lo', 'CI low', 'percent:1'], ['hi', 'CI high', 'percent:1']], $rows,
                number_format($s['confidence'] * 100).' % Wilson confidence intervals.'),
        ];
    }
}
