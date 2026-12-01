<?php

namespace App\Modules\Reporting\Sections;

use App\Modules\Reporting\Document\ReportContext;

final class TimeStatisticsSection extends Section
{
    public function type(): string
    {
        return 'time_statistics';
    }

    public function title(ReportContext $c): string
    {
        return 'Time statistics';
    }

    protected function blocks(ReportContext $c): ?array
    {
        $time = $c->analysis('time');
        if (! $time || ! $time['elements']) {
            return null;
        }
        $rows = [];
        $box = [];
        foreach ($time['elements'] as $e) {
            $name = trim(($e['element']['code'] ?? '').' '.$e['element']['name']);
            $s = $e['stats'];
            $rows[] = [$name, $s['n'], $s['mean_s'], $s['median_s'], $s['sd_s'], $s['cv'], $s['min_s'], $s['max_s'], count($e['outliers'])];
            $box[] = ['label' => $e['element']['code'] ?: $e['element']['name'], ...$e['box'], 'outliers' => array_column($e['outliers'], 'duration_s')];
        }
        $blocks = [
            self::chart('box', 'How long does each '.mb_strtolower($c->term('element')).' take, and how consistent is it?', ['items' => $box, 'unit' => 's']),
            self::table([
                ['element', $c->term('element')], ['n', 'n', 'integer'], ['mean', 'Mean (s)', 'number:1'], ['median', 'Median (s)', 'number:1'],
                ['sd', 'Std dev (s)', 'number:2'], ['cv', 'CV', 'percent:1'], ['min', 'Min (s)', 'number:1'], ['max', 'Max (s)', 'number:1'], ['outliers', 'Outliers', 'integer'],
            ], $rows, 'Outliers are flagged with Tukey fences and remain in the figures.'),
        ];

        $cycle = $c->analysis('cycle');
        if ($cycle && ($cycle['applicable'] ?? false) && $cycle['cycles_complete'] > 1) {
            $blocks[] = self::heading(ucfirst($c->term('cycle')).' time');
            $blocks[] = self::chart('run', 'Is the process stable from one '.mb_strtolower($c->term('cycle')).' to the next?', [
                'values' => array_column($cycle['run'], 'total_s'),
                'labels' => array_map(fn ($r) => (string) $r['index'], $cycle['run']),
                'mean' => $cycle['control']['mean_s'], 'ucl' => $cycle['control']['ucl_s'], 'lcl' => $cycle['control']['lcl_s'],
                'flags' => array_map(fn ($r) => $r['outlier'] !== null || $r['out_of_control'], $cycle['run']),
                'unit' => 's',
            ]);
            $blocks[] = self::facts([
                ['Complete '.$c->term('cycle', true), (string) $cycle['cycles_complete']],
                ['Mean', self::secs($cycle['stats']['mean_s'])],
                ['Range', self::secs($cycle['stats']['min_s']).' – '.self::secs($cycle['stats']['max_s'])],
                ['Coefficient of variation', self::pct($cycle['stats']['cv'])],
                ['Control limits (I-chart)', self::secs($cycle['control']['lcl_s']).' – '.self::secs($cycle['control']['ucl_s'])],
            ]);
            $blocks[] = self::chart('pareto', 'Where does the '.mb_strtolower($c->term('cycle')).' time go?', [
                'labels' => array_map(fn ($r) => $r['element']['code'] ?: $r['element']['name'], $cycle['contribution']),
                'values' => array_column($cycle['contribution'], 'mean_s'),
                'cumulative' => array_column($cycle['contribution'], 'cumulative_share'),
                'unit' => 's',
            ]);
        }

        return $blocks;
    }
}
