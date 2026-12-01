<?php

namespace App\Modules\Reporting\Sections;

use App\Modules\Engagement\Models\StudyMember;
use App\Modules\Reporting\Document\ReportContext;

final class StudyTeamSection extends Section
{
    public const ROLE_LABELS = [
        'project_manager' => 'Project manager', 'lead' => 'Study lead', 'industrial_engineer' => 'Industrial engineer', 'observer' => 'Observer',
        'analyst' => 'Analyst', 'sme' => 'Subject-matter expert', 'customer_representative' => 'Customer representative', 'reviewer' => 'Reviewer', 'approver' => 'Approver',
    ];

    public function type(): string
    {
        return 'study_team';
    }

    public function title(ReportContext $c): string
    {
        return 'Study team';
    }

    protected function blocks(ReportContext $c): ?array
    {
        $study = $c->study();
        if (! $study) {
            return null;
        }
        $members = StudyMember::query()->where('study_id', $study->id)->with('user:id,name')->get()
            ->sortBy(fn ($m) => array_search($m->role, array_keys(self::ROLE_LABELS), true));
        if ($members->isEmpty()) {
            return null;
        }

        return [self::table([['name', 'Name'], ['role', 'Role']], $members->map(fn ($m) => [$m->user?->name ?? '—', self::ROLE_LABELS[$m->role] ?? $m->role])->values()->all())];
    }
}
