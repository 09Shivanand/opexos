<?php

namespace App\Modules\Intelligence\Context;

use App\Modules\Engagement\Models\Study;
use App\Modules\Improvement\Models\Finding;
use App\Modules\Improvement\Models\FindingEvidence;
use App\Modules\Improvement\Models\Recommendation;

/** A finding, its frozen evidence, the study facts around it and what is already recommended. */
final class FindingContextBuilder
{
    public function __construct(private readonly StudyContextBuilder $study) {}

    /** @return array<string, mixed> */
    public function build(Finding $finding): array
    {
        $study = Study::query()->findOrFail($finding->study_id);
        $base = $this->study->build($study, false);
        $finding->loadMissing(['category', 'severity']);

        return [
            'finding' => [
                'ref' => "finding:{$finding->id}", 'title' => $finding->title, 'description' => $finding->description,
                'root_cause' => $finding->root_cause, 'kpi_impact' => $finding->kpi_impact,
                'category' => $finding->category?->label, 'severity' => $finding->severity?->label,
            ],
            'evidence' => FindingEvidence::query()->where('finding_id', $finding->id)->orderBy('created_at')->get()->map(fn (FindingEvidence $e) => [
                'ref' => "evidence:{$e->id}", 'type' => $e->type, 'note' => $e->note, 'shows' => self::snapshot($e),
            ])->all(),
            'existing_recommendations' => Recommendation::query()->where('finding_id', $finding->id)->whereNotIn('status', ['rejected'])->pluck('title')->all(),
            'study' => $base['study'],
            'domain' => $base['domain'],
            'metrics' => $base['metrics'],
            'elements' => $base['elements'],
            'delays' => $base['delays'],
            'motions' => $base['motions'],
        ];
    }

    /** Evidence snapshots without people's names. @return array<string, mixed> */
    private static function snapshot(FindingEvidence $e): array
    {
        $s = $e->snapshot;
        unset($s['observer'], $s['notes'], $s['input_hash'], $s['study_settings'], $s['inputs']);

        return $s;
    }
}
