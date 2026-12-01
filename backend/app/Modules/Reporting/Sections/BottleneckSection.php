<?php

namespace App\Modules\Reporting\Sections;

use App\Modules\Reporting\Document\ReportContext;

/** Measured vs potential bottlenecks, kept apart; AI suggestions are not printed as findings. */
final class BottleneckSection extends Section
{
    public function type(): string
    {
        return 'bottlenecks';
    }

    public function title(ReportContext $c): string
    {
        return 'Bottlenecks';
    }

    protected function blocks(ReportContext $c): ?array
    {
        $b = $c->analysis('bottleneck');
        if (! $b || ! $b['stations']) {
            return null;
        }
        $row = fn ($s) => [trim(($s['element']['code'] ?? '').' '.$s['element']['name']), $s['mean_s'], $s['capacity_per_hour'], $s['utilisation'], $s['reason'] ?? ''];
        $cols = [['step', $c->term('element')], ['mean', 'Mean (s)', 'number:1'], ['cap', 'Capacity / h', 'number:1'], ['util', 'Utilisation', 'percent:0'], ['why', 'Basis']];
        $blocks = [];
        $blocks[] = self::heading('Measured bottleneck');
        $blocks[] = $b['measured'] ? self::table($cols, array_map($row, $b['measured'])) : self::p('No step is shown to limit capacity by the data collected.');
        if ($b['potential']) {
            $blocks[] = self::heading('Potential bottlenecks');
            $blocks[] = self::table($cols, array_map($row, $b['potential']), 'Potential: the step stands out, but capacity against demand has not been shown.');
        }
        if ($b['note']) {
            $blocks[] = self::note($b['note']);
        }

        return $blocks;
    }
}
