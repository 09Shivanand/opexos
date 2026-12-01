<?php

namespace App\Modules\Analysis\Patterns;

use App\Modules\Analysis\Models\StudyPattern;
use App\Modules\Analysis\Services\StudyAnalysisService;
use App\Modules\Analysis\Services\StudyDataset;
use App\Modules\Engagement\Models\Study;
use Illuminate\Support\Facades\DB;

/**
 * Runs every detector over a study's valid data and keeps study_patterns in step:
 * new patterns are added, existing ones refreshed (their review status kept), and open
 * patterns that no longer hold are removed.
 */
final class PatternDetector
{
    /** @var list<class-string<Detector>> */
    public const DETECTORS = [
        HighWaitingDetector::class, RecurringDelayDetector::class, VariationDetector::class, BottleneckDetector::class,
        GroupDifferenceDetector::class, MovementDetector::class, OutlierClusterDetector::class,
    ];

    public function __construct(private readonly StudyAnalysisService $analysis) {}

    /** @return list<PatternCandidate> */
    public function candidates(Study $study): array
    {
        $data = new StudyDataset($study);
        if (count($data->rows) < 5) {
            return [];
        }
        $a = [
            'time' => $this->analysis->time($data),
            'cycle' => $this->analysis->cycle($data),
            'motion' => $this->analysis->motion($data),
            'delays' => $this->analysis->delays($data),
        ];
        foreach (['operator', 'shift', 'batch'] as $dim) {
            $a["comparison:{$dim}"] = $this->analysis->comparison($data, ['dimension' => $dim]);
        }
        $out = [];
        $enabled = $study->methodology()->detectors();
        foreach (self::DETECTORS as $class) {
            $detector = new $class;
            if (in_array($detector->key(), $enabled, true)) {
                array_push($out, ...$detector->detect($data, $a));
            }
        }
        usort($out, fn ($x, $y) => $y->score <=> $x->score);

        return $out;
    }

    /** @return list<StudyPattern> current patterns, best first */
    public function refresh(Study $study): array
    {
        $candidates = $this->candidates($study);

        return DB::transaction(function () use ($study, $candidates) {
            $seen = [];
            foreach ($candidates as $c) {
                $seen[] = $c->fingerprint;
                $p = StudyPattern::query()->firstOrNew(['study_id' => $study->id, 'fingerprint' => $c->fingerprint]);
                $changed = ! $p->exists || $p->statement !== $c->statement;
                $p->fill([
                    'detector' => $c->detector, 'title' => $c->title, 'statement' => $c->statement, 'figures' => $c->figures,
                    'evidence_refs' => $c->evidence, 'score' => round($c->score, 4), 'detected_at' => now(),
                ]);
                if ($changed && $p->exists) {
                    // The figures moved: an earlier AI explanation no longer matches them.
                    $p->explanation = null;
                    $p->hypotheses = [];
                    $p->ai_interaction_id = null;
                }
                StudyPattern::withoutAuditing(fn () => $p->save());
            }
            StudyPattern::query()->where('study_id', $study->id)->where('status', 'open')->whereNull('finding_id')
                ->when($seen, fn ($q) => $q->whereNotIn('fingerprint', $seen))->delete();

            return StudyPattern::query()->where('study_id', $study->id)->orderByRaw("CASE status WHEN 'open' THEN 0 WHEN 'converted' THEN 1 ELSE 2 END")->orderByDesc('score')->get()->all();
        });
    }
}
