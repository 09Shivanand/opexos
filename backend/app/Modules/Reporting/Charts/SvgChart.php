<?php

namespace App\Modules\Reporting\Charts;

/**
 * Server-side SVG charts for PDF reports, drawn from the same section data the web charts use.
 * Plain shapes and text only (dompdf's SVG support), every bar labelled with its value, and
 * waste highlighted by pattern and label as well as colour.
 */
final class SvgChart
{
    private const W = 680;

    private const FONT = 'DejaVu Sans, sans-serif';

    public function __construct(private readonly string $primary = '#1F4E79') {}

    /** @param array<string, mixed> $data */
    public function render(string $kind, array $data): string
    {
        return match ($kind) {
            'bar' => $this->bar($data),
            'pareto' => $this->pareto($data),
            'stacked' => $this->stacked($data),
            'run' => $this->run($data),
            'box' => $this->box($data),
            'yamazumi' => $this->yamazumi($data),
            'segments' => $this->segments($data),
            'waterfall' => $this->waterfall($data),
            default => '',
        };
    }

    /** Horizontal bars (labels read easily), optional confidence whiskers. */
    private function bar(array $d): string
    {
        $labels = $d['labels'];
        $values = array_map('floatval', $d['values']);
        $n = count($values);
        if ($n === 0) {
            return '';
        }
        $rowH = 24;
        $left = 190;
        $right = 70;
        $h = 20 + $n * $rowH;
        $max = max(array_merge($values, array_map('floatval', $d['high'] ?? [])) ?: [1]) ?: 1;
        $scale = (self::W - $left - $right) / $max;
        $out = $this->open($h);
        foreach ($values as $i => $v) {
            $y = 10 + $i * $rowH;
            $out .= $this->text(8, $y + 15, self::clip((string) $labels[$i], 30), 'start', 10);
            $out .= sprintf('<rect x="%d" y="%d" width="%.1f" height="16" fill="%s"/>', $left, $y + 3, max(1, $v * $scale), $this->primary);
            if (isset($d['low'][$i], $d['high'][$i])) {
                $x1 = $left + $d['low'][$i] * $scale;
                $x2 = $left + $d['high'][$i] * $scale;
                $out .= sprintf('<line x1="%.1f" y1="%d" x2="%.1f" y2="%d" stroke="#333" stroke-width="1.2"/>', $x1, $y + 11, $x2, $y + 11);
                $out .= sprintf('<line x1="%.1f" y1="%d" x2="%.1f" y2="%d" stroke="#333"/><line x1="%.1f" y1="%d" x2="%.1f" y2="%d" stroke="#333"/>', $x1, $y + 6, $x1, $y + 16, $x2, $y + 6, $x2, $y + 16);
            }
            $out .= $this->text($left + max($v * $scale, $d['high'][$i] ?? 0) + 6, $y + 15, self::num($v).' '.($d['unit'] ?? ''), 'start', 9, '#333');
        }

        return $out.'</svg>';
    }

    /** Vertical bars sorted descending with a cumulative-share line. */
    private function pareto(array $d): string
    {
        $values = array_map('floatval', $d['values']);
        $n = count($values);
        if ($n === 0) {
            return '';
        }
        $h = 240;
        [$l, $r, $t, $b] = [50, 50, 14, 46];
        $pw = self::W - $l - $r;
        $ph = $h - $t - $b;
        $max = max($values) ?: 1;
        $bw = $pw / $n;
        $out = $this->open($h).$this->axes($l, $t, $pw, $ph, $max, $d['unit'] ?? '');
        $points = [];
        foreach ($values as $i => $v) {
            $x = $l + $i * $bw;
            $bh = $v / $max * $ph;
            $waste = (bool) ($d['highlight'][$i] ?? false);
            $out .= sprintf('<rect x="%.1f" y="%.1f" width="%.1f" height="%.1f" fill="%s" %s/>', $x + $bw * 0.15, $t + $ph - $bh, $bw * 0.7, $bh, $waste ? '#B23B3B' : $this->primary, $waste ? 'stroke="#000" stroke-dasharray="3,2"' : '');
            $chars = max(4, (int) floor($bw / 5));
            $lines = self::wrap((string) $d['labels'][$i], $chars, 2);
            foreach ($lines as $li => $line) {
                $out .= $this->text($x + $bw / 2, $t + $ph + 12 + $li * 10, $line, 'middle', 8);
            }
            if ($waste) {
                $out .= $this->text($x + $bw / 2, $t + $ph + 12 + count($lines) * 10, 'waste', 'middle', 7, '#B23B3B');
            }
            $cum = (float) ($d['cumulative'][$i] ?? 0);
            $points[] = sprintf('%.1f,%.1f', $x + $bw / 2, $t + $ph - $cum * $ph);
        }
        $out .= '<polyline fill="none" stroke="#E08A00" stroke-width="2" points="'.implode(' ', $points).'"/>';
        foreach ($points as $p) {
            [$px, $py] = explode(',', $p);
            $out .= sprintf('<circle cx="%s" cy="%s" r="2.5" fill="#E08A00"/>', $px, $py);
        }
        $out .= $this->text(self::W - $r + 4, $t + 8, '100 %', 'start', 8, '#E08A00');
        $out .= $this->text(self::W - $r + 4, $t + $ph, '0 %', 'start', 8, '#E08A00');

        return $out.'</svg>';
    }

    /** 100 % stacked horizontal bars (VA / BVA / NVA). */
    private function stacked(array $d): string
    {
        $labels = $d['labels'];
        $n = count($labels);
        if ($n === 0) {
            return '';
        }
        $colors = ['va' => '#2E7D32', 'bva' => '#F2B705', 'nva' => '#B23B3B'];
        $rowH = 22;
        $left = 120;
        $h = 40 + $n * $rowH;
        $pw = self::W - $left - 20;
        $out = $this->open($h);
        foreach ($labels as $i => $label) {
            $y = 8 + $i * $rowH;
            $out .= $this->text(8, $y + 14, self::clip((string) $label, 18), 'start', 9);
            $x = $left;
            foreach ($d['series'] as $s) {
                $w = (float) ($s['values'][$i] ?? 0) * $pw;
                if ($w <= 0) {
                    continue;
                }
                $out .= sprintf('<rect x="%.1f" y="%d" width="%.1f" height="16" fill="%s"/>', $x, $y + 2, $w, $colors[$s['key']] ?? '#888');
                if ($w > 28) {
                    $out .= $this->text($x + $w / 2, $y + 14, round($s['values'][$i] * 100).'%', 'middle', 8, '#fff');
                }
                $x += $w;
            }
        }
        $ly = $h - 14;
        $lx = $left;
        foreach ($d['series'] as $s) {
            $out .= sprintf('<rect x="%d" y="%d" width="10" height="10" fill="%s"/>', $lx, $ly - 9, $colors[$s['key']] ?? '#888');
            $out .= $this->text($lx + 14, $ly, $s['name'], 'start', 9);
            $lx += 170;
        }

        return $out.'</svg>';
    }

    /** Run chart with mean and control limits; flagged points drawn as open diamonds. */
    private function run(array $d): string
    {
        $values = array_map('floatval', $d['values']);
        $n = count($values);
        if ($n < 2) {
            return '';
        }
        $h = 230;
        [$l, $r, $t, $b] = [50, 70, 12, 30];
        $pw = self::W - $l - $r;
        $ph = $h - $t - $b;
        // Zoom to the data so cycle-to-cycle variation is visible; the axis states the range.
        $hiV = max(array_merge($values, [(float) ($d['ucl'] ?? 0)]));
        $loV = min(array_merge($values, isset($d['lcl']) && $d['lcl'] > 0 ? [(float) $d['lcl']] : []));
        $pad = max(($hiV - $loV) * 0.1, $hiV * 0.01, 0.5);
        $min = max(0.0, $loV - $pad);
        $max = $hiV + $pad;
        $x = fn ($i) => $l + ($n === 1 ? 0 : $i / ($n - 1) * $pw);
        $y = fn ($v) => $t + $ph - ($v - $min) / ($max - $min) * $ph;
        $out = $this->open($h).$this->axes($l, $t, $pw, $ph, $max, $d['unit'] ?? '', $min);
        foreach (['mean' => ['#555', 'Mean', ''], 'ucl' => ['#B23B3B', 'UCL', '5,3'], 'lcl' => ['#B23B3B', 'LCL', '5,3']] as $k => [$color, $label, $dash]) {
            if (isset($d[$k]) && $d[$k] !== null && $d[$k] >= $min && $d[$k] <= $max) {
                $out .= sprintf('<line x1="%d" y1="%.1f" x2="%d" y2="%.1f" stroke="%s" stroke-dasharray="%s"/>', $l, $y($d[$k]), $l + $pw, $y($d[$k]), $color, $dash);
                $out .= $this->text($l + $pw + 4, $y($d[$k]) + 3, $label.' '.self::num($d[$k]), 'start', 8, $color);
            }
        }
        $pts = [];
        foreach ($values as $i => $v) {
            $pts[] = sprintf('%.1f,%.1f', $x($i), $y($v));
        }
        $out .= '<polyline fill="none" stroke="'.$this->primary.'" stroke-width="1.5" points="'.implode(' ', $pts).'"/>';
        foreach ($values as $i => $v) {
            $out .= ! empty($d['flags'][$i])
                ? sprintf('<polygon points="%.1f,%.1f %.1f,%.1f %.1f,%.1f %.1f,%.1f" fill="#fff" stroke="#B23B3B" stroke-width="1.5"/>', $x($i), $y($v) - 5, $x($i) + 5, $y($v), $x($i), $y($v) + 5, $x($i) - 5, $y($v))
                : sprintf('<circle cx="%.1f" cy="%.1f" r="2.5" fill="%s"/>', $x($i), $y($v), $this->primary);
        }
        $step = max(1, (int) ceil($n / 15));
        for ($i = 0; $i < $n; $i += $step) {
            $out .= $this->text($x($i), $t + $ph + 14, (string) ($d['labels'][$i] ?? $i + 1), 'middle', 8);
        }

        return $out.'</svg>';
    }

    /** Horizontal box plots; outliers as open circles. */
    private function box(array $d): string
    {
        $items = $d['items'];
        $n = count($items);
        if ($n === 0) {
            return '';
        }
        $rowH = 24;
        $left = 110;
        $h = 34 + $n * $rowH;
        $pw = self::W - $left - 20;
        $all = [];
        foreach ($items as $it) {
            array_push($all, (float) $it['max_s'], ...array_map('floatval', $it['outliers'] ?? []));
        }
        $max = (max($all) ?: 1) * 1.05;
        $sx = fn ($v) => $left + (float) $v / $max * $pw;
        $out = $this->open($h);
        foreach ($items as $i => $it) {
            if ($it['median_s'] === null) {
                continue;
            }
            $y = 6 + $i * $rowH + 11;
            $out .= $this->text(8, $y + 4, self::clip((string) $it['label'], 16), 'start', 9);
            $out .= sprintf('<line x1="%.1f" y1="%d" x2="%.1f" y2="%d" stroke="#555"/>', $sx($it['min_s']), $y, $sx($it['max_s']), $y);
            $out .= sprintf('<rect x="%.1f" y="%d" width="%.1f" height="14" fill="#DCE6F0" stroke="%s"/>', $sx($it['q1_s']), $y - 7, max(1, $sx($it['q3_s']) - $sx($it['q1_s'])), $this->primary);
            $out .= sprintf('<line x1="%.1f" y1="%d" x2="%.1f" y2="%d" stroke="%s" stroke-width="2"/>', $sx($it['median_s']), $y - 7, $sx($it['median_s']), $y + 7, $this->primary);
            foreach ($it['outliers'] ?? [] as $o) {
                $out .= sprintf('<circle cx="%.1f" cy="%d" r="3" fill="none" stroke="#B23B3B" stroke-width="1.2"/>', $sx($o), $y);
            }
        }
        $ty = $h - 8;
        foreach ([0, 0.25, 0.5, 0.75, 1] as $f) {
            $out .= $this->text($left + $f * $pw, $ty, self::num($max * $f).($f === 1 ? ' '.($d['unit'] ?? '') : ''), 'middle', 8, '#555');
        }

        return $out.'</svg>';
    }

    /**
     * Yamazumi: one vertical stack per station, a block per task (labelled with its code), the
     * station total on top and a dashed takt line. Stations above takt are outlined in red.
     */
    private function yamazumi(array $d): string
    {
        $stations = $d['stations'];
        $n = count($stations);
        if ($n === 0) {
            return '';
        }
        $takt = isset($d['takt']) ? (float) $d['takt'] : null;
        $h = 280;
        [$l, $r, $t, $b] = [50, 70, 18, 40];
        $pw = self::W - $l - $r;
        $ph = $h - $t - $b;
        $max = max(array_merge(array_map(fn ($s) => (float) $s['total'], $stations), $takt !== null ? [$takt] : [])) * 1.08 ?: 1;
        $bw = $pw / $n;
        $palette = [$this->primary, '#5B8DB8', '#8FB3D9', '#3E6E99', '#A9C4E0', '#2A5F8F'];
        $out = $this->open($h).$this->axes($l, $t, $pw, $ph, $max, $d['unit'] ?? 's');
        foreach ($stations as $i => $s) {
            $x = $l + $i * $bw + $bw * 0.15;
            $w = $bw * 0.7;
            $y = $t + $ph;
            foreach ($s['segments'] as $j => $seg) {
                $sh = (float) $seg['value'] / $max * $ph;
                $y -= $sh;
                $out .= sprintf('<rect x="%.1f" y="%.1f" width="%.1f" height="%.1f" fill="%s" stroke="#fff" stroke-width="1"/>', $x, $y, $w, $sh, $palette[$j % count($palette)]);
                if ($sh >= 11 && $w >= 24) {
                    $out .= $this->text($x + $w / 2, $y + $sh / 2 + 3, self::clip((string) $seg['label'], max(3, (int) floor($w / 6))), 'middle', 8, '#fff');
                }
            }
            $over = $takt !== null && (float) $s['total'] > $takt + 1e-9;
            if ($over) {
                $out .= sprintf('<rect x="%.1f" y="%.1f" width="%.1f" height="%.1f" fill="none" stroke="#B23B3B" stroke-width="2" stroke-dasharray="4,2"/>', $x, $y, $w, $t + $ph - $y);
            }
            $out .= $this->text($x + $w / 2, $y - 4, self::num((float) $s['total']).($over ? ' ▲' : ''), 'middle', 8, $over ? '#B23B3B' : '#333');
            $out .= $this->text($x + $w / 2, $t + $ph + 13, self::clip((string) $s['label'], max(4, (int) floor($bw / 5.5))), 'middle', 8);
        }
        if ($takt !== null) {
            $ty = $t + $ph - $takt / $max * $ph;
            $out .= sprintf('<line x1="%d" y1="%.1f" x2="%.1f" y2="%.1f" stroke="#E08A00" stroke-width="1.5" stroke-dasharray="6,3"/>', $l, $ty, $l + $pw, $ty);
            $out .= $this->text($l + $pw + 4, $ty + 3, 'Takt '.self::num($takt), 'start', 8, '#E08A00');
        }

        return $out.'</svg>';
    }

    /** Horizontal bars split into absolute segments (e.g. internal / external setup time). */
    private function segments(array $d): string
    {
        $labels = $d['labels'];
        $n = count($labels);
        if ($n === 0) {
            return '';
        }
        $colors = ['internal' => '#B23B3B', 'external' => '#2E7D32', 'removed' => '#BBBBBB'];
        $rowH = 26;
        $left = 120;
        $right = 80;
        $h = 40 + $n * $rowH;
        $pw = self::W - $left - $right;
        $totals = array_map(fn ($i) => array_sum(array_map(fn ($s) => (float) ($s['values'][$i] ?? 0), $d['series'])), array_keys($labels));
        $max = max($totals) ?: 1;
        $out = $this->open($h);
        foreach ($labels as $i => $label) {
            $y = 8 + $i * $rowH;
            $out .= $this->text(8, $y + 15, self::clip((string) $label, 18), 'start', 9);
            $x = $left;
            foreach ($d['series'] as $s) {
                $v = (float) ($s['values'][$i] ?? 0);
                $w = $v / $max * $pw;
                if ($w <= 0) {
                    continue;
                }
                $out .= sprintf('<rect x="%.1f" y="%d" width="%.1f" height="18" fill="%s"/>', $x, $y + 2, $w, $colors[$s['key']] ?? '#888');
                if ($w > 40) {
                    $out .= $this->text($x + $w / 2, $y + 15, self::num($v), 'middle', 8, '#fff');
                }
                $x += $w;
            }
            $out .= $this->text($x + 6, $y + 15, self::num($totals[$i]).' '.($d['unit'] ?? ''), 'start', 9, '#333');
        }
        $ly = $h - 12;
        $lx = $left;
        foreach ($d['series'] as $s) {
            $out .= sprintf('<rect x="%d" y="%d" width="10" height="10" fill="%s"/>', $lx, $ly - 9, $colors[$s['key']] ?? '#888');
            $out .= $this->text($lx + 14, $ly, $s['name'], 'start', 9);
            $lx += 190;
        }

        return $out.'</svg>';
    }

    /**
     * Horizontal loss waterfall: "total" rows start at zero, "loss" rows float from where the
     * previous level ends, so each loss is drawn where it is taken off. Losses are red with a dashed
     * outline and their label starts with a minus, so they read without colour (dompdf has no patterns).
     */
    private function waterfall(array $d): string
    {
        $steps = $d['steps'];
        $n = count($steps);
        if ($n === 0) {
            return '';
        }
        $rowH = 24;
        $left = 190;
        $right = 90;
        $h = 16 + $n * $rowH;
        $max = max(array_map(fn ($s) => (float) $s['value'], array_filter($steps, fn ($s) => $s['kind'] === 'total'))) ?: 1;
        $scale = (self::W - $left - $right) / $max;
        $out = $this->open($h);
        $level = 0.0;
        foreach ($steps as $i => $st) {
            $y = 8 + $i * $rowH;
            $v = (float) $st['value'];
            $out .= $this->text(8, $y + 15, self::clip((string) $st['label'], 32), 'start', 9, $st['kind'] === 'total' ? '#111' : '#555');
            if ($st['kind'] === 'total') {
                $level = $v;
                $out .= sprintf('<rect x="%d" y="%d" width="%.1f" height="16" fill="%s"/>', $left, $y + 3, max(1, $v * $scale), $this->primary);
                $label = self::duration($v, $d['unit'] ?? '');
                $x = $left + $v * $scale + 6;
            } else {
                $from = $level - max(0.0, $v);
                $out .= sprintf('<rect x="%.1f" y="%d" width="%.1f" height="16" fill="#B23B3B" stroke="#5E1A1A" stroke-dasharray="3,2"/>', $left + max(0.0, $from) * $scale, $y + 3, max(1, max(0.0, $v) * $scale));
                $label = '- '.self::duration($v, $d['unit'] ?? '');
                $x = $left + $level * $scale + 6;
                $level = $from;
            }
            $out .= $this->text($x, $y + 15, $label, 'start', 9, '#333');
        }

        return $out.'</svg>';
    }

    private function open(int $h): string
    {
        return sprintf('<svg xmlns="http://www.w3.org/2000/svg" width="%d" height="%d" viewBox="0 0 %d %d"><rect width="100%%" height="100%%" fill="#fff"/>', self::W, $h, self::W, $h);
    }

    private function axes(int $l, int $t, float $pw, float $ph, float $max, string $unit, float $min = 0.0): string
    {
        $out = sprintf('<line x1="%d" y1="%d" x2="%d" y2="%.1f" stroke="#999"/>', $l, $t, $l, $t + $ph);
        $out .= sprintf('<line x1="%d" y1="%.1f" x2="%.1f" y2="%.1f" stroke="#999"/>', $l, $t + $ph, $l + $pw, $t + $ph);
        foreach ([0, 0.5, 1] as $f) {
            $yy = $t + $ph - $f * $ph;
            $out .= sprintf('<line x1="%d" y1="%.1f" x2="%.1f" y2="%.1f" stroke="#eee"/>', $l + 1, $yy, $l + $pw, $yy);
            $out .= $this->text($l - 4, $yy + 3, self::num($min + ($max - $min) * $f), 'end', 8, '#555');
        }

        return $out.$this->text($l - 4, $t - 2 > 0 ? $t - 2 : 8, $unit, 'end', 8, '#555');
    }

    private function text(float $x, float $y, string $s, string $anchor = 'start', int $size = 9, string $fill = '#111'): string
    {
        return sprintf('<text x="%.1f" y="%.1f" font-size="%d" font-family="%s" fill="%s" text-anchor="%s">%s</text>', $x, $y, $size, self::FONT, $fill, $anchor, self::e($s));
    }

    /** Seconds as "3 h 05 min" / "12 min 30 s" when the unit is seconds; other units as numbers. */
    private static function duration(float $v, string $unit): string
    {
        if ($unit !== 's' || abs($v) < 120) {
            return self::num($v).' '.$unit;
        }
        $m = (int) round(abs($v) / 60);

        return ($v < 0 ? '-' : '').($m >= 60 ? sprintf('%d h %02d min', intdiv($m, 60), $m % 60) : sprintf('%d min', $m));
    }

    private static function num(float $v): string
    {
        return abs($v) >= 100 ? number_format($v, 0) : number_format($v, 1);
    }

    /** @return list<string> */
    private static function wrap(string $s, int $width, int $maxLines): array
    {
        $lines = explode("\n", wordwrap($s, $width, "\n", true));
        if (count($lines) > $maxLines) {
            $lines = array_slice($lines, 0, $maxLines);
            $lines[$maxLines - 1] = self::clip($lines[$maxLines - 1].'…', $width);
        }

        return $lines;
    }

    private static function clip(string $s, int $n): string
    {
        return mb_strlen($s) > $n ? mb_substr($s, 0, $n - 1).'…' : $s;
    }

    private static function e(string $s): string
    {
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
