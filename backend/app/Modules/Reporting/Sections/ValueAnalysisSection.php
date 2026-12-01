<?php

namespace App\Modules\Reporting\Sections;

use App\Modules\Reporting\Document\ReportContext;

final class ValueAnalysisSection extends Section
{
    public function type(): string
    {
        return 'value_analysis';
    }

    public function title(ReportContext $c): string
    {
        return 'Value-added analysis';
    }

    protected function blocks(ReportContext $c): ?array
    {
        $v = $c->analysis('value');
        if (! $v || ($v['total_s'] ?? 0) <= 0) {
            return null;
        }
        $labels = ['va' => 'Value-adding', 'bva' => 'Business value-adding', 'nva' => 'Non-value-adding', 'unclassified' => 'Not classified'];
        $rows = [];
        foreach ($labels as $k => $label) {
            if ($k === 'unclassified' && $v['counts']['unclassified'] === 0) {
                continue;
            }
            $rows[] = [$label, $v['counts'][$k], $v['split'][$k]['time_s'], $v['split'][$k]['share']];
        }
        $elements = array_map(fn ($e) => $e['element']['code'] ?: $e['element']['name'], $v['by_element']);
        $series = [];
        foreach (['va', 'bva', 'nva'] as $k) {
            $series[] = ['name' => $labels[$k], 'key' => $k, 'values' => array_map(fn ($e) => $e[$k]['share'] ?? 0, $v['by_element'])];
        }

        return [
            self::chart('stacked', 'How much of the work adds value?', ['labels' => $elements, 'series' => $series, 'percent' => true]),
            self::table([['class', 'Class'], ['n', 'Observations', 'integer'], ['time', 'Time (s)', 'number:1'], ['share', 'Share', 'percent:1']], $rows),
            self::note('Classes follow each observation\'s value classification, or the default set on the process '.mb_strtolower($c->term('element')).'.'),
        ];
    }
}
