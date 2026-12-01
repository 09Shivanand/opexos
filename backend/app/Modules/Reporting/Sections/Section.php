<?php

namespace App\Modules\Reporting\Sections;

use App\Modules\Reporting\Document\ReportContext;

/**
 * A report section: format-independent content (paragraphs, facts, typed tables, charts)
 * that the PDF, XLSX and future renderers draw in their own way.
 *
 * Block shapes:
 *   paragraph  {text}
 *   note       {text}                          muted remark
 *   facts      {items: [[label, value], ...]}
 *   table      {columns: [{key, label, format}], rows: [[...]], caption?}
 *              formats: text, integer, number:N, percent:N (fraction 0..1), seconds, date
 *   chart      {chart: bar|stacked|pareto|run|box|yamazumi|segments|waterfall, question, data}
 *   heading    {text}
 */
abstract class Section
{
    abstract public function type(): string;

    abstract public function title(ReportContext $c): string;

    /** @return list<array<string, mixed>>|null null when the section does not apply */
    abstract protected function blocks(ReportContext $c): ?array;

    /** @return array<string, mixed>|null */
    public function build(ReportContext $c): ?array
    {
        $blocks = $this->blocks($c);
        if ($blocks === null || $blocks === []) {
            return null;
        }

        return ['type' => $this->type(), 'title' => $this->title($c), 'blocks' => $blocks];
    }

    protected static function p(string $text): array
    {
        return ['type' => 'paragraph', 'text' => $text];
    }

    protected static function note(string $text): array
    {
        return ['type' => 'note', 'text' => $text];
    }

    protected static function heading(string $text): array
    {
        return ['type' => 'heading', 'text' => $text];
    }

    /** @param list<array{0: string, 1: string|int|float|null}> $items */
    protected static function facts(array $items): array
    {
        return ['type' => 'facts', 'items' => array_values(array_filter($items, fn ($i) => $i[1] !== null && $i[1] !== ''))];
    }

    /**
     * @param  list<array{0: string, 1: string, 2?: string}>  $columns  [key, label, format]
     * @param  list<list<mixed>>  $rows
     */
    protected static function table(array $columns, array $rows, ?string $caption = null): array
    {
        return [
            'type' => 'table',
            'columns' => array_map(fn ($c) => ['key' => $c[0], 'label' => $c[1], 'format' => $c[2] ?? 'text'], $columns),
            'rows' => $rows,
            'caption' => $caption,
        ];
    }

    /** @param array<string, mixed> $data */
    protected static function chart(string $kind, string $question, array $data): array
    {
        return ['type' => 'chart', 'chart' => $kind, 'question' => $question, 'data' => $data];
    }

    protected static function pct(?float $share, int $decimals = 1): string
    {
        return $share === null ? '–' : number_format($share * 100, $decimals).' %';
    }

    protected static function secs(?float $s): string
    {
        if ($s === null) {
            return '–';
        }
        if ($s < 120) {
            return number_format($s, 1).' s';
        }
        $m = intdiv((int) round($s), 60);

        return $m < 120 ? sprintf('%d min %02d s', $m, (int) round($s) % 60) : sprintf('%d h %02d min', intdiv($m, 60), $m % 60);
    }

    protected static function methodLabel(string $method): string
    {
        return \App\Modules\Methodology\MethodologyRegistry::find($method)?->name() ?? $method;
    }
}
