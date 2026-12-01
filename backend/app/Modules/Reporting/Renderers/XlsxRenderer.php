<?php

namespace App\Modules\Reporting\Renderers;

use Carbon\CarbonImmutable;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

/**
 * One sheet per section. Numbers stay numbers with real formats (durations in seconds with
 * the unit in the header, shares as percentages), so the workbook can be analysed further.
 */
final class XlsxRenderer
{
    /** @param array<string, mixed> $document */
    public function render(array $document): string
    {
        $path = tempnam(sys_get_temp_dir(), 'opx').'.xlsx';
        $options = new Options;
        $options->DEFAULT_COLUMN_WIDTH = 16;
        $options->setColumnWidth(44, 1);
        $writer = new Writer($options);
        $writer->setCreator($document['branding']['white_label'] ? $document['branding']['company_name'] : 'OpExOS');
        $writer->openToFile($path);

        $color = ltrim(preg_match('/^#[0-9a-fA-F]{6}$/', (string) $document['branding']['primary_color']) ? $document['branding']['primary_color'] : '#1F4E79', '#');
        $title = (new Style)->setFontBold()->setFontSize(14);
        $head = (new Style)->setFontBold()->setFontColor('FFFFFF')->setBackgroundColor($color);
        $bold = (new Style)->setFontBold();
        $muted = (new Style)->setFontColor('666666')->setFontItalic();
        $wrap = (new Style)->setShouldWrapText();
        $styles = [];
        $styleFor = function (string $format) use (&$styles) {
            return $styles[$format] ??= match (true) {
                $format === 'integer' => (new Style)->setFormat('#,##0'),
                str_starts_with($format, 'number:') => (new Style)->setFormat((int) substr($format, 7) > 0 ? '#,##0.'.str_repeat('0', (int) substr($format, 7)) : '#,##0'),
                str_starts_with($format, 'percent:') => (new Style)->setFormat((int) substr($format, 8) > 0 ? '0.'.str_repeat('0', (int) substr($format, 8)).'%' : '0%'),
                $format === 'seconds' => (new Style)->setFormat('#,##0.0'),
                $format === 'date' => (new Style)->setFormat('yyyy-mm-dd'),
                $format === 'datetime' => (new Style)->setFormat('yyyy-mm-dd hh:mm:ss'),
                default => null,
            };
        };

        $names = [];
        foreach ($document['sections'] as $i => $section) {
            $sheet = $i === 0 ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
            $sheet->setName(self::sheetName($section['title'], $names));
            $writer->addRow(Row::fromValues([$section['title']], $title));
            $writer->addRow(Row::fromValues([]));

            foreach ($section['blocks'] as $b) {
                switch ($b['type']) {
                    case 'heading':
                        $writer->addRow(Row::fromValues([$b['text']], $bold));
                        break;
                    case 'paragraph':
                        $writer->addRow(new Row([Cell::fromValue($b['text'], $wrap)]));
                        break;
                    case 'note':
                        $writer->addRow(Row::fromValues([$b['text']], $muted));
                        break;
                    case 'facts':
                        foreach ($b['items'] as [$k, $v]) {
                            $writer->addRow(new Row([Cell::fromValue($k, $bold), Cell::fromValue(is_scalar($v) ? $v : json_encode($v))]));
                        }
                        break;
                    case 'chart':
                        // Charts become their data, under the question they answer.
                        $writer->addRow(Row::fromValues([$b['question']], $bold));
                        foreach (self::chartRows($b) as $r) {
                            $writer->addRow(Row::fromValues($r));
                        }
                        break;
                    case 'table':
                        $writer->addRow(Row::fromValues(array_column($b['columns'], 'label'), $head));
                        foreach ($b['rows'] as $row) {
                            $cells = [];
                            foreach ($b['columns'] as $j => $c) {
                                $v = $row[$j] ?? null;
                                if (in_array($c['format'], ['date', 'datetime'], true) && $v) {
                                    $v = CarbonImmutable::parse($v)->toDateTimeImmutable();
                                }
                                if (Formatter::numeric($c['format']) && ! is_numeric($v)) {
                                    $v = $v === '–' ? null : $v;
                                }
                                $cells[] = Cell::fromValue(is_numeric($v) && Formatter::numeric($c['format']) ? (float) $v : (is_bool($v) ? ($v ? 'Yes' : 'No') : $v), $styleFor($c['format']));
                            }
                            $writer->addRow(new Row($cells));
                        }
                        if (! empty($b['caption'])) {
                            $writer->addRow(Row::fromValues([$b['caption']], $muted));
                        }
                        break;
                }
                $writer->addRow(Row::fromValues([]));
            }
        }
        $writer->close();
        $bytes = (string) file_get_contents($path);
        @unlink($path);

        return $bytes;
    }

    /** @return list<list<mixed>> */
    private static function chartRows(array $b): array
    {
        $d = $b['data'];

        return match ($b['chart']) {
            'bar', 'pareto' => array_map(fn ($l, $v) => [$l, $v], $d['labels'], $d['values']),
            'run' => array_map(fn ($l, $v) => [$l, $v], $d['labels'] ?? array_keys($d['values']), $d['values']),
            'stacked' => array_merge([['', ...array_column($d['series'], 'name')]], array_map(fn ($i) => [$d['labels'][$i], ...array_map(fn ($s) => $s['values'][$i] ?? null, $d['series'])], array_keys($d['labels']))),
            'segments' => array_merge([['', ...array_column($d['series'], 'name')]], array_map(fn ($i) => [$d['labels'][$i], ...array_map(fn ($s) => $s['values'][$i] ?? null, $d['series'])], array_keys($d['labels']))),
            'yamazumi' => array_merge([['Station', 'Task', 'Time (s)']], ...array_map(fn ($st) => [...array_map(fn ($seg) => [$st['label'], $seg['label'], $seg['value']], $st['segments']), [$st['label'], 'Total', $st['total']]], $d['stations']), ...[isset($d['takt']) ? [['Takt', '', $d['takt']]] : []]),
            'waterfall' => array_merge([['Step', 'Kind', 'Value']], array_map(fn ($st) => [$st['label'], $st['kind'], $st['value']], $d['steps'])),
            'box' => array_merge([['', 'Min', 'Q1', 'Median', 'Q3', 'Max']], array_map(fn ($x) => [$x['label'], $x['min_s'], $x['q1_s'], $x['median_s'], $x['q3_s'], $x['max_s']], $d['items'])),
            default => [],
        };
    }

    /** @param array<string, true> $used */
    private static function sheetName(string $title, array &$used): string
    {
        $base = mb_substr(preg_replace('/[\\\\\/?*\[\]:]/', ' ', $title) ?: 'Sheet', 0, 28);
        $name = $base;
        for ($i = 2; isset($used[mb_strtolower($name)]); $i++) {
            $name = mb_substr($base, 0, 26).' '.$i;
        }
        $used[mb_strtolower($name)] = true;

        return $name;
    }
}
