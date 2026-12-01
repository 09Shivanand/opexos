<?php

namespace App\Modules\Reporting\Sections;

use App\Modules\Engagement\Models\Study;
use App\Modules\Reporting\Document\ReportContext;
use Illuminate\Support\Facades\DB;

final class ProjectOverviewSection extends Section
{
    public function type(): string
    {
        return 'project_overview';
    }

    public function title(ReportContext $c): string
    {
        return $c->term('project').' overview';
    }

    protected function blocks(ReportContext $c): ?array
    {
        $p = $c->project();
        $counts = DB::table('observations')->whereIn('study_id', $c->studies()->pluck('id'))->where('status', 'submitted')->where('data_quality', '!=', 'excluded')
            ->selectRaw('study_id, count(*) c')->groupBy('study_id')->pluck('c', 'study_id');
        $blocks = [];
        if ($p->objective) {
            $blocks[] = self::heading('Objective');
            $blocks[] = self::p($p->objective);
        }
        if ($p->scope) {
            $blocks[] = self::heading('Scope');
            $blocks[] = self::p($p->scope);
        }
        $blocks[] = self::table(
            [['code', 'Code'], ['name', $c->term('study')], ['method', 'Method'], ['status', 'Status'], ['n', 'Valid observations', 'integer'], ['progress', 'Progress', 'percent:0']],
            $c->studies()->map(fn (Study $s) => [
                $s->code, $s->name, self::methodLabel($s->method), ucfirst(str_replace('_', ' ', $s->status)), (int) ($counts[$s->id] ?? 0),
                $s->planned_observation_count ? min(1, ($counts[$s->id] ?? 0) / $s->planned_observation_count) : null,
            ])->values()->all(),
        );

        return $blocks;
    }
}
