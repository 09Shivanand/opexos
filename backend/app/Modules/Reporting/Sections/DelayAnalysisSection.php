<?php

namespace App\Modules\Reporting\Sections;

use App\Modules\Reporting\Document\ReportContext;

final class DelayAnalysisSection extends Section
{
    public function type(): string
    {
        return 'delay_analysis';
    }

    public function title(ReportContext $c): string
    {
        return 'Delay analysis';
    }

    protected function blocks(ReportContext $c): ?array
    {
        $d = $c->analysis('delays');
        if (! $d || ! $d['reasons']) {
            return null;
        }
        $rows = array_map(fn ($r) => [$r['label'], $r['count'], $r['time_s'], $r['mean_s'], $r['share_of_delay'], $r['cycle_frequency']], $d['reasons']);

        return [
            self::chart('bar', 'Which delays recur, and how much time do they cost?', ['labels' => array_column($d['reasons'], 'label'), 'values' => array_column($d['reasons'], 'time_s'), 'unit' => 's']),
            self::facts([['Time with a delay reason', self::secs($d['delay_s']).' ('.self::pct($d['delay_share']).' of observed time)']]),
            self::table([['reason', 'Reason'], ['n', 'Occurrences', 'integer'], ['time', 'Time lost (s)', 'number:1'], ['mean', 'Mean (s)', 'number:1'], ['share', 'Share of delay', 'percent:1'], ['freq', ucfirst($c->term('cycle', true)).' affected', 'percent:0']], $rows),
        ];
    }
}
