<?php

namespace App\Modules\Reporting\Sections;

use App\Modules\Improvement\Models\Action;
use App\Modules\Reporting\Document\ReportContext;

final class ActionPlanSection extends Section
{
    public function type(): string
    {
        return 'action_plan';
    }

    public function title(ReportContext $c): string
    {
        return 'Action plan';
    }

    protected function blocks(ReportContext $c): ?array
    {
        $actions = $c->actions();
        if ($actions->isEmpty()) {
            return [self::p('No '.mb_strtolower($c->term('action', true)).' have been planned yet.')];
        }
        $label = ['open' => 'Open', 'assigned' => 'Assigned', 'in_progress' => 'In progress', 'blocked' => 'Blocked', 'completed' => 'Completed', 'validated' => 'Validated', 'closed' => 'Closed'];
        $counts = $actions->countBy('status');

        return [
            self::facts([
                ['Open', (string) collect(Action::ACTIVE)->sum(fn ($s) => $counts[$s] ?? 0)],
                ['Blocked', (string) ($counts['blocked'] ?? 0)],
                ['Overdue', (string) $actions->filter->isOverdue()->count()],
                ['Completed, awaiting validation', (string) ($counts['completed'] ?? 0)],
                ['Validated or closed', (string) (($counts['validated'] ?? 0) + ($counts['closed'] ?? 0))],
            ]),
            self::table(
                [['p', 'Priority', 'integer'], ['title', $c->term('action')], ['rec', $c->term('recommendation')], ['owner', 'Owner'], ['due', 'Due', 'date'], ['status', 'Status']],
                $actions->map(fn (Action $a) => [
                    $a->priority, $a->title, $a->recommendation?->title ?? '–', $a->owner?->name ?? $a->owner_name ?? '–', $a->due_on?->toDateString(),
                    ($label[$a->status] ?? $a->status).($a->isOverdue() ? ' — overdue' : ''),
                ])->all(),
            ),
        ];
    }
}
