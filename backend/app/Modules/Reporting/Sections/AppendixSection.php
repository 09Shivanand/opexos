<?php

namespace App\Modules\Reporting\Sections;

use App\Modules\Reporting\Document\ReportContext;
use Illuminate\Support\Facades\DB;

/** Method notes, the classifications used and the vocabulary of this workspace. */
final class AppendixSection extends Section
{
    public function type(): string
    {
        return 'appendix';
    }

    public function title(ReportContext $c): string
    {
        return 'Appendix';
    }

    protected function blocks(ReportContext $c): ?array
    {
        $blocks = [
            self::heading('Method notes'),
            self::facts([
                ['Mean, median, standard deviation', 'Sample statistics of valid observations; standard deviation uses n − 1.'],
                ['Outliers', 'Tukey fences: below Q1 − k·IQR or above Q3 + k·IQR. Flagged, never removed.'],
                ['Normal time', 'Observed time × performance rating ÷ 100 (100 = normal pace).'],
                ['Standard time', 'Normal time × (1 + allowance).'],
                ['Required observations', 'n′ = (z · s ÷ (a · x̄))² for accuracy ±a at the chosen confidence.'],
                ['Proportions', 'Work-sampling shares with Wilson confidence intervals.'],
                ['Control limits', 'Individuals chart: mean ± 2.66 × average moving range.'],
            ]),
        ];

        $studyIds = $c->studies()->pluck('id');
        $used = DB::table('observation_classifications as oc')->join('observations as o', 'o.id', '=', 'oc.observation_id')
            ->join('classification_values as v', 'v.id', '=', 'oc.value_id')->join('classification_schemes as s', 's.id', '=', 'oc.scheme_id')
            ->whereIn('o.study_id', $studyIds)->where('o.status', 'submitted')->whereIn('oc.source', ['human', 'default'])
            ->selectRaw('s.name as scheme, v.label, v.description, count(*) c')->groupBy('s.name', 'v.label', 'v.description')->orderBy('s.name')->orderBy('v.label')->get();
        if ($used->isNotEmpty()) {
            $blocks[] = self::heading('Classifications used');
            $blocks[] = self::table([['scheme', 'Scheme'], ['value', 'Value'], ['desc', 'Meaning'], ['n', 'Used', 'integer']], $used->map(fn ($r) => [$r->scheme, $r->label, $r->description, (int) $r->c])->all());
        }

        $blocks[] = self::heading('Glossary');
        $terms = [];
        foreach (['organization', 'org_unit', 'project', 'study', 'observation', 'element', 'cycle', 'operator', 'batch', 'shift', 'finding', 'recommendation', 'action'] as $k) {
            $terms[] = [$c->term($k), self::glossary($k)];
        }
        $blocks[] = self::facts($terms);

        if ($c->isStudy() && ($hash = $c->analysis('time')['input_hash'] ?? null)) {
            $blocks[] = self::note('Data fingerprint '.substr($hash, 0, 16).': the analysis in this report can be reproduced from the observations it was computed from.');
        }

        return $blocks;
    }

    private static function glossary(string $key): string
    {
        return match ($key) {
            'organization' => 'The customer whose operations are studied.',
            'org_unit' => 'A level of the customer\'s site hierarchy.',
            'project' => 'An improvement engagement with objectives, scope and team.',
            'study' => 'A planned measurement of a process with one method.',
            'observation' => 'One timed or sampled record captured in the field.',
            'element' => 'The smallest observed unit of work in the process map.',
            'cycle' => 'One complete pass through the observed elements.',
            'operator' => 'A person whose work was observed, identified by code.',
            'batch' => 'A production lot, run, campaign or order the work belonged to.',
            'shift' => 'The working shift during which an observation was made.',
            'finding' => 'An evidence-backed statement about the process, approved by a reviewer.',
            'recommendation' => 'An approved proposal to address a finding.',
            'action' => 'A task, with an owner and due date, that implements a recommendation.',
            default => '',
        };
    }
}
