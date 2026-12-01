<?php

namespace App\Modules\Reporting\Sections;

use App\Modules\Reporting\Document\ReportContext;

final class MotionAnalysisSection extends Section
{
    public function type(): string
    {
        return 'motion_analysis';
    }

    public function title(ReportContext $c): string
    {
        return 'Motion analysis';
    }

    protected function blocks(ReportContext $c): ?array
    {
        $m = $c->analysis('motion');
        if (! $m || ! $m['categories'] || ($m['classified_share'] ?? 0) <= 0) {
            return null;
        }
        // Shares and the Pareto are of the time that has a motion recorded.
        $classified = array_values(array_filter($m['categories'], fn ($x) => $x['value_id'] !== null));
        $total = array_sum(array_column($classified, 'time_s')) ?: 1;
        $cum = 0;
        $rows = [];
        foreach ($classified as $x) {
            $cum += $x['time_s'] / $total;
            $rows[] = [$x['label'].($x['waste'] ? ' (waste)' : ''), $x['count'], $x['time_s'], $x['time_s'] / $total, min(1, $cum)];
        }

        return [
            self::chart('pareto', 'Which motions take the time, and which of them are waste?', [
                'labels' => array_column($classified, 'label'),
                'values' => array_column($classified, 'time_s'),
                'cumulative' => array_column($rows, 4),
                'highlight' => array_column($classified, 'waste'),
                'unit' => 's',
            ]),
            self::facts([
                ['Waiting (share of all observed time)', self::pct($m['waiting_share'])],
                ['Walking and transport', self::pct($m['walking_share'])],
                ['Searching', self::pct($m['searching_share'])],
                ['Observed time with a motion recorded', self::pct($m['classified_share'])],
            ]),
            self::table([['motion', 'Motion'], ['count', 'Count', 'integer'], ['time', 'Time (s)', 'number:1'], ['share', 'Share', 'percent:1'], ['cum', 'Cumulative', 'percent:1']], $rows),
        ];
    }
}
