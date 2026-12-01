<?php

namespace App\Modules\Reporting\Sections;

use App\Modules\Improvement\Models\Finding;
use App\Modules\Improvement\Models\FindingEvidence;
use App\Modules\Reporting\Document\ReportContext;

/** Approved findings only, each with its evidence summarised from the frozen snapshots. */
final class FindingsSection extends Section
{
    public function type(): string
    {
        return 'findings';
    }

    public function title(ReportContext $c): string
    {
        return $c->term('finding', true);
    }

    protected function blocks(ReportContext $c): ?array
    {
        $findings = $c->findings();
        if ($findings->isEmpty()) {
            return [self::p('No '.mb_strtolower($c->term('finding', true)).' have been approved yet.')];
        }
        $blocks = [];
        if ($text = $c->narrative('findings_narrative')) {
            $blocks[] = self::p($text);
        }
        $blocks[] = self::table(
            [['n', '#', 'integer'], ['title', $c->term('finding')], ['severity', 'Severity'], ['category', 'Category'], ['evidence', 'Evidence', 'integer']],
            $findings->values()->map(fn (Finding $f, $i) => [$i + 1, $f->title, $f->severity?->label ?? '–', $f->category?->label ?? '–', $f->evidence_count])->all(),
        );
        $evidence = FindingEvidence::query()->whereIn('finding_id', $findings->pluck('id'))->orderBy('created_at')->get()->groupBy('finding_id');
        foreach ($findings->values() as $i => $f) {
            $blocks[] = self::heading(($i + 1).'. '.$f->title);
            $blocks[] = self::p($f->description);
            $blocks[] = self::facts([
                ['Severity', $f->severity?->label],
                ['Category', $f->category?->label],
                [$c->isStudy() ? null : $c->term('study'), $c->isStudy() ? null : "{$f->study?->code} {$f->study?->name}"],
                ['Root cause', $f->root_cause],
                ['KPI impact', trim(($f->kpi ? $f->kpi->name.': ' : '').($f->kpi_impact ?? '')) ?: null],
                ['Origin', $f->origin === 'ai' ? 'Suggested by AI, reviewed and approved by a person' : null],
            ]);
            $items = ($evidence[$f->id] ?? collect())->map(fn (FindingEvidence $e) => self::describe($e))->filter()->values()->all();
            if ($items) {
                $blocks[] = self::table([['type', 'Evidence'], ['detail', 'What it showed']], $items);
            }
        }

        return $blocks;
    }

    /** @return array{0: string, 1: string}|null */
    private static function describe(FindingEvidence $e): ?array
    {
        $s = $e->snapshot;
        $note = $e->note ? " — {$e->note}" : '';

        return match ($e->type) {
            'observation' => ['Observation', trim(($s['element'] ?? '').' · '.number_format((float) ($s['duration_s'] ?? 0), 1).' s'.(isset($s['cycle_no']) ? " · cycle {$s['cycle_no']}" : '').(isset($s['started_at']) ? ' · '.\Carbon\CarbonImmutable::parse($s['started_at'])->format('j M H:i') : '')).$note],
            'metric' => ['Metric', ($s['context'] ? $s['context'].': ' : '').self::metricName($s['metric_key'] ?? '').' = '.(is_float($s['value'] ?? null) ? number_format($s['value'], 3) : json_encode($s['value'] ?? null)).$note],
            'kpi_value' => ['KPI', ($s['kpi'] ?? 'KPI').' = '.(isset($s['value']) ? number_format((float) $s['value'], 2) : 'no data').' '.($s['unit'] ?? '').$note],
            'attachment' => ['Attachment', trim(($s['kind'] ?? 'file').': '.($s['caption'] ?? $s['file_name'] ?? '')).$note],
            'pattern' => ['Pattern', ($s['statement'] ?? $s['title'] ?? '').$note],
            default => null,
        };
    }

    private static function metricName(string $key): string
    {
        $path = substr($key, strpos($key, ':') + 1);
        $leaf = preg_replace('/\[[^\]]*\]/', '', $path);

        return str_replace(['.', '_s', '_'], [' ', ' (s)', ' '], $leaf);
    }
}
