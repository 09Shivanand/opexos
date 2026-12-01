<?php

namespace App\Modules\Reporting\Renderers;

use App\Modules\Reporting\Charts\SvgChart;
use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * HTML → PDF with dompdf (pure PHP; remote fetching disabled, so a report can never reach
 * the network). Charts are inline SVG images; header, footer and page numbers on every page.
 */
final class PdfRenderer
{
    /**
     * @param  array<string, mixed>  $document  {title, subtitle, sections, branding, logo}
     */
    public function render(array $document): string
    {
        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setDefaultFont('DejaVu Sans');
        $options->setChroot([sys_get_temp_dir()]);
        $options->setTempDir(sys_get_temp_dir());

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($this->html($document), 'UTF-8');
        $dompdf->setPaper($document['branding']['paper_size'] === 'letter' ? 'letter' : 'a4', 'portrait');
        $dompdf->render();

        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $w = $canvas->get_width();
        $h = $canvas->get_height();
        $canvas->page_text($w - 110, $h - 28, 'Page {PAGE_NUM} of {PAGE_COUNT}', $font, 8, [0.35, 0.35, 0.35]);

        return (string) $dompdf->output();
    }

    /** @param array<string, mixed> $doc */
    public function html(array $doc): string
    {
        $b = $doc['branding'];
        $color = preg_match('/^#[0-9a-fA-F]{6}$/', (string) $b['primary_color']) ? $b['primary_color'] : '#1F4E79';
        $charts = new SvgChart($color);
        $e = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');

        $footerLeft = trim(implode(' · ', array_filter([$b['confidentiality_label'], $b['footer_text']])));
        $attribution = $b['white_label'] ? '' : 'Prepared with OpExOS';
        $header = $e($b['header_text'] ?: $b['company_name']).' — '.$e($doc['title']);

        $css = <<<CSS
            @page { margin: 26mm 16mm 22mm 16mm; }
            body { font-family: 'DejaVu Sans', sans-serif; font-size: 9.5pt; color: #1b1b1b; line-height: 1.4; }
            .hdr { position: fixed; top: -18mm; left: 0; right: 0; height: 10mm; border-bottom: 1.5px solid {$color}; font-size: 8pt; color: #444; }
            .hdr img { height: 8mm; float: right; }
            .ftr { position: fixed; bottom: -14mm; left: 0; right: 0; font-size: 7.5pt; color: #555; border-top: 0.5px solid #bbb; padding-top: 2mm; }
            .attr { position: fixed; bottom: -14mm; right: 32mm; font-size: 7.5pt; color: #555; padding-top: 2mm; }
            h1 { color: {$color}; font-size: 22pt; margin: 30mm 0 4mm; }
            h2 { color: {$color}; font-size: 14pt; margin: 0 0 3mm; padding-bottom: 1.5mm; border-bottom: 1px solid #d0d7de; }
            h3 { font-size: 10.5pt; margin: 5mm 0 1.5mm; }
            .section { page-break-before: always; }
            .cover { page-break-before: avoid; }
            .cover .logo { height: 18mm; margin-top: 10mm; }
            .subtitle { font-size: 12pt; color: #444; margin-bottom: 10mm; }
            table { width: 100%; border-collapse: collapse; margin: 2mm 0 4mm; page-break-inside: auto; }
            th { background: {$color}; color: #fff; font-weight: bold; text-align: left; padding: 1.6mm 1.8mm; font-size: 8pt; }
            td { padding: 1.3mm 1.8mm; border-bottom: 0.5px solid #d9d9d9; font-size: 8.3pt; vertical-align: top; }
            td.num, th.num { text-align: right; }
            tr:nth-child(even) td { background: #f6f8fa; }
            table.facts td { border: none; background: none !important; padding: 0.8mm 1.8mm; }
            table.facts td.k { color: #555; width: 38%; }
            .caption { font-size: 7.5pt; color: #555; margin-top: -2mm; margin-bottom: 4mm; }
            .note { font-size: 8pt; color: #555; border-left: 2px solid #c8c8c8; padding-left: 2.5mm; margin: 2mm 0 4mm; }
            .question { font-weight: bold; font-size: 9pt; margin: 3mm 0 1mm; }
            .chart img { width: 100%; }
            CSS;

        $html = '<!doctype html><html><head><meta charset="utf-8"><style>'.$css.'</style></head><body>';
        $html .= '<div class="hdr">'.($doc['logo'] ? '<img src="'.$doc['logo'].'" alt="">' : '').$header.'</div>';
        // No floats in fixed elements: dompdf then mis-sizes wrapping table rows.
        $html .= '<div class="ftr">'.$e($footerLeft).'</div>'.($attribution ? '<div class="attr">'.$e($attribution).'</div>' : '');

        foreach ($doc['sections'] as $i => $section) {
            if ($section['type'] === 'cover') {
                $html .= '<div class="cover">'.($doc['logo'] ? '<img class="logo" src="'.$doc['logo'].'" alt="">' : '');
                $html .= '<h1>'.$e($doc['title']).'</h1><div class="subtitle">'.$e($doc['subtitle']).'</div>';
            } else {
                $html .= '<div class="section"><h2>'.$e($section['title']).'</h2>';
            }
            foreach ($section['blocks'] as $block) {
                $html .= $this->block($block, $charts, $e);
            }
            $html .= '</div>';
        }

        return $html.'</body></html>';
    }

    private function block(array $b, SvgChart $charts, callable $e): string
    {
        switch ($b['type']) {
            case 'paragraph':
                return '<p>'.nl2br($e($b['text'])).'</p>';
            case 'note':
                return '<div class="note">'.$e($b['text']).'</div>';
            case 'heading':
                return '<h3>'.$e($b['text']).'</h3>';
            case 'facts':
                $rows = '';
                foreach ($b['items'] as [$k, $v]) {
                    $rows .= '<tr><td class="k">'.$e($k).'</td><td>'.$e($v).'</td></tr>';
                }

                return $rows ? '<table class="facts">'.$rows.'</table>' : '';
            case 'chart':
                $svg = $charts->render($b['chart'], $b['data']);

                return $svg === '' ? '' : '<div class="question">'.$e($b['question']).'</div><div class="chart"><img src="data:image/svg+xml;base64,'.base64_encode($svg).'" alt="'.$e($b['question']).'"></div>';
            case 'table':
                $limit = $b['pdf_limit'] ?? null;
                $rows = $limit ? array_slice($b['rows'], 0, $limit) : $b['rows'];
                // Fixed layout with explicit widths: numbers narrow, text shares the rest.
                $num = count(array_filter($b['columns'], fn ($c) => Formatter::numeric($c['format']) || in_array($c['format'], ['date', 'datetime'], true)));
                $text = max(1, count($b['columns']) - $num);
                $numW = min(12, 40 / max(1, $num));
                $textW = (100 - $numW * $num) / $text;
                $h = '<table><colgroup>';
                foreach ($b['columns'] as $c) {
                    $h .= sprintf('<col style="width: %.1f%%">', Formatter::numeric($c['format']) || in_array($c['format'], ['date', 'datetime'], true) ? $numW : $textW);
                }
                $h .= '</colgroup><tr>';
                foreach ($b['columns'] as $c) {
                    $h .= '<th'.(Formatter::numeric($c['format']) ? ' class="num"' : '').'>'.$e($c['label']).'</th>';
                }
                $h .= '</tr>';
                foreach ($rows as $row) {
                    $h .= '<tr>';
                    foreach ($b['columns'] as $j => $c) {
                        $h .= '<td'.(Formatter::numeric($c['format']) ? ' class="num"' : '').'>'.$e(Formatter::cell($row[$j] ?? null, $c['format'])).'</td>';
                    }
                    $h .= '</tr>';
                }
                $h .= '</table>';
                $caption = $b['caption'] ?? null;
                if ($limit && count($b['rows']) > $limit) {
                    $caption = trim(($caption ?? '').' The first '.$limit.' rows are shown; the Excel report contains all of them.');
                }

                return $h.($caption ? '<div class="caption">'.$e($caption).'</div>' : '');
        }

        return '';
    }
}
