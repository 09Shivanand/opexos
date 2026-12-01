<?php

namespace App\Modules\Intelligence\Providers;

use App\Modules\Intelligence\Contracts\AiProvider;
use App\Modules\Intelligence\Support\AiRequest;
use App\Modules\Intelligence\Support\AiResponse;

/**
 * Deterministic, offline provider for tests, CI and demo workspaces. It follows the same
 * rules a real model is held to: it only restates figures present in the context, cites
 * context references, and states its uncertainty. Its wording is plain and templated —
 * good enough to exercise every review flow, never presented as a real model.
 */
final class FakeAiProvider implements AiProvider
{
    public function name(): string
    {
        return 'fake';
    }

    public function model(): string
    {
        return 'fake-1';
    }

    public function complete(AiRequest $request): AiResponse
    {
        $out = match ($request->capability) {
            'classification' => $this->classification($request->context),
            'patterns' => $this->patterns($request->context),
            'findings' => $this->findings($request->context),
            'recommendations' => $this->recommendations($request->context),
            'report_drafting' => $this->narrative($request->context),
            default => ['error' => 'unknown capability'],
        };
        $in = (int) ceil(strlen(json_encode($request->context)) / 4) + (int) ceil(strlen($request->prompt) / 4);
        $text = json_encode($out, JSON_UNESCAPED_UNICODE);

        return AiResponse::fromText($text, $in, (int) ceil(strlen($text) / 4), $this->model());
    }

    private const KEYWORDS = [
        'waiting' => ['wait', 'waiting', 'queue', 'idle', 'busy', 'not available', 'delayed'],
        'searching' => ['search', 'looking for', 'missing', 'find'],
        'walking' => ['walk', 'walked', 'fetch', 'went to'],
        'transport' => ['carry', 'forklift', 'trolley', 'transport'],
        'inspection' => ['inspect', 'check', 'verify'],
        'cleaning' => ['clean', 'wipe'],
    ];

    private function classification(array $c): array
    {
        $suggestions = [];
        foreach ($c['candidates'] ?? [] as $o) {
            $note = mb_strtolower(trim(($o['notes'] ?? '').' '.implode(' ', $o['tags'] ?? [])));
            $semantic = null;
            $hit = null;
            foreach (self::KEYWORDS as $sem => $words) {
                foreach ($words as $w) {
                    if ($note !== '' && str_contains($note, $w)) {
                        [$semantic, $hit] = [$sem, $w];
                        break 2;
                    }
                }
            }
            $long = ($o['ratio_to_median'] ?? 1) >= 2;
            if (! $semantic && $long) {
                $semantic = 'waiting';
            }
            if (! $semantic) {
                continue;
            }
            foreach ($c['options'] ?? [] as $scheme => $values) {
                foreach ($values as $v) {
                    // Delay reasons need the note to name the reason; other schemes match on meaning.
                    $named = $note !== '' && (str_contains($note, mb_strtolower($v['code'])) || self::mentions($note, $v['label']));
                    $fits = $scheme === 'delay_reason' ? $named : ($v['semantic'] ?? null) === $semantic;
                    if (! $fits) {
                        continue;
                    }
                    $reason = $hit ? "Note mentions “{$hit}”" : 'Duration is well above the element median';
                    if ($long) {
                        $reason .= " and the duration is {$o['ratio_to_median']}× the element median";
                    }
                    $suggestions[] = ['observation_id' => $o['id'], 'scheme' => $scheme, 'value_code' => $v['code'], 'confidence' => $hit && $long ? 'high' : ($hit ? 'medium' : 'low'), 'reason' => $reason.'.'];
                    break;
                }
            }
        }

        return ['suggestions' => $suggestions, 'assumptions' => ['Observer notes describe what happened during the timed interval.'], 'limitations' => ['Observations without notes are judged on duration alone.']];
    }

    private static function mentions(string $note, string $label): bool
    {
        foreach (preg_split('/\W+/u', mb_strtolower($label)) as $word) {
            if (mb_strlen($word) >= 4 && ! in_array($word, ['waiting', 'delay', 'other'], true) && str_contains($note, $word)) {
                return true;
            }
        }

        return false;
    }

    private const HYPOTHESES = [
        'high_waiting' => ['Upstream supply or equipment is not ready when the operator needs it.', 'Work is released in batches, so operators wait between them.'],
        'recurring_delay' => ['The shared resource behind this delay is planned for other work at the same time.', 'There is no signal that tells the resource the step is about to start.'],
        'unusual_variation' => ['The method is not standardised, so each person does it differently.', 'Some cycles include interruptions that are not recorded separately.'],
        'bottleneck' => ['The step contains work that could be done before the cycle starts.', 'The step depends on equipment or skill that only some operators have.'],
        'group_difference' => ['Different methods or experience levels between the groups.', 'Different conditions (material, equipment state) when each group was observed.'],
        'excess_movement' => ['Tools or materials are stored away from the point of use.', 'The layout makes operators cross the area to complete the cycle.'],
        'outlier_cluster' => ['A condition specific to that period (material, staffing, equipment) slowed the work.'],
    ];

    private function patterns(array $c): array
    {
        $out = [];
        foreach (array_values($c['patterns'] ?? []) as $i => $p) {
            $out[] = [
                'pattern_id' => $p['id'],
                'rank' => $i + 1,
                'explanation' => 'In plain terms: '.lcfirst($p['statement']).' This is measured directly from the valid observations of the study.',
                'hypotheses' => self::HYPOTHESES[$p['detector']] ?? ['The cause needs to be confirmed with the people doing the work.'],
            ];
        }

        return ['patterns' => $out, 'confidence' => $out ? 'medium' : 'low', 'assumptions' => ['The observed period is representative of normal operation.'], 'limitations' => ['Causes are hypotheses until confirmed on the shop floor.']];
    }

    private const CATEGORY = ['high_waiting' => 'waste', 'recurring_delay' => 'waste', 'excess_movement' => 'waste', 'unusual_variation' => 'variation', 'outlier_cluster' => 'variation', 'bottleneck' => 'bottleneck', 'group_difference' => 'standard_work'];

    private function findings(array $c): array
    {
        $severityCodes = array_column($c['severity_options'] ?? [], 'code');
        $categoryCodes = array_column($c['category_options'] ?? [], 'code');
        $out = [];
        foreach ($c['patterns'] ?? [] as $p) {
            $category = self::CATEGORY[$p['detector']] ?? null;
            $severity = ($p['score'] ?? 0) >= 0.3 ? 'high' : 'medium';
            $out[] = [
                'pattern_ids' => [$p['id']],
                'title' => $p['title'],
                'description' => $p['statement'].' The figures come from the study analysis and are linked as evidence.',
                'category_code' => in_array($category, $categoryCodes, true) ? $category : null,
                'severity_code' => in_array($severity, $severityCodes, true) ? $severity : null,
                'root_cause_hypotheses' => self::HYPOTHESES[$p['detector']] ?? [],
                'confidence' => 'medium',
            ];
        }

        return ['findings' => array_slice($out, 0, 5), 'assumptions' => ['Each finding rests only on the pattern it cites.'], 'limitations' => ['Severity is a suggestion; the reviewer decides.']];
    }

    private const IDEAS = [
        'waste' => [['Stage materials and tools at the point of use', 'Removes the waiting, walking or searching the evidence shows, by preparing what the step needs before the cycle starts.', 'S'],
            ['Signal the supporting resource before the step starts', 'A simple call or visual signal lets the shared resource be ready when the step begins.', 'S']],
        'variation' => [['Write and train a standard method for the step', 'A single documented sequence reduces the spread between cycles and people.', 'M']],
        'bottleneck' => [['Move preparation work outside the cycle', 'Work that can be done in advance shortens the largest contributor to the cycle.', 'M']],
        'standard_work' => [['Share the faster method across groups', 'Observing and documenting how the faster group works lets others adopt it.', 'S']],
    ];

    private function recommendations(array $c): array
    {
        $text = mb_strtolower(($c['finding']['title'] ?? '').' '.($c['finding']['description'] ?? '').' '.($c['finding']['category'] ?? ''));
        $kind = match (true) {
            str_contains($text, 'vari') || str_contains($text, 'unstable') => 'variation',
            str_contains($text, 'contributor') || str_contains($text, 'bottleneck') => 'bottleneck',
            str_contains($text, 'longer than') || str_contains($text, 'operator') => 'standard_work',
            default => 'waste',
        };
        $refs = array_column($c['evidence'] ?? [], 'ref');
        $existing = array_map('mb_strtolower', $c['existing_recommendations'] ?? []);
        $out = [];
        foreach (self::IDEAS[$kind] as $i => [$title, $why, $effort]) {
            if (in_array(mb_strtolower($title), $existing, true)) {
                continue;
            }
            $out[] = [
                'title' => $title, 'rationale' => $why, 'expected_impact' => 'Reduces the time lost described in the finding; size the gain with a follow-up study.',
                'effort' => $effort, 'priority' => $i + 1, 'confidence' => 'medium',
                'assumptions' => ['The people doing the work agree the cause is as described.'], 'evidence_refs' => $refs,
            ];
        }

        return ['recommendations' => $out, 'limitations' => ['Impact is qualitative: no figure in the evidence supports a number.']];
    }

    private function narrative(array $c): array
    {
        $findings = $c['approved_findings'] ?? [];
        $recs = $c['approved_recommendations'] ?? [];
        $name = $c['study']['name'] ?? $c['project']['name'] ?? 'the study';
        $metrics = [];
        foreach ($c['metrics'] ?? [] as $m) {
            $metrics[$m['ref']] = $m;
        }
        $lines = [];
        if (isset($metrics['cycle:stats.mean_s'])) {
            $lines[] = "The average cycle took {$metrics['cycle:stats.mean_s']['value']} s over {$metrics['cycle:cycles_complete']['value']} complete cycles.";
        }
        if (isset($metrics['value:split.va.share'])) {
            $lines[] = "Value-adding work was {$metrics['value:split.va.share']['value']} % of observed time.";
        }
        $top = array_slice(array_column($findings, 'title'), 0, 3);
        $summary = trim("This report covers {$name}. ".implode(' ', $lines).' '
            .($top ? 'The main approved findings are: '.implode('; ', $top).'.' : 'No findings have been approved yet.')
            .($recs ? ' '.count($recs).' approved recommendations address them.' : ''));
        $method = $c['study']['method'] ?? null;

        $wanted = $c['sections_requested'] ?? ['executive_summary', 'methodology', 'findings_narrative', 'conclusion'];

        return [
            'sections' => array_values(array_filter([
                ['section' => 'executive_summary', 'content' => $summary],
                $method ? ['section' => 'methodology', 'content' => 'Observers timed each element of the process in the field. Only submitted observations were analysed; corrections replaced original values with the reason recorded, and unusual times were flagged rather than removed.'] : null,
                $findings ? ['section' => 'findings_narrative', 'content' => implode("\n\n", array_map(fn ($f) => "{$f['title']}. {$f['description']}", $findings))] : null,
                ['section' => 'conclusion', 'content' => $recs ? 'Implementing the approved recommendations and confirming the effect with a follow-up study is the next step.' : 'The next step is to review the findings with the team and agree recommendations.'],
            ], fn ($s) => $s !== null && in_array($s['section'], $wanted, true))),
            'confidence' => 'medium',
            'assumptions' => ['Only approved findings and recommendations are described.'],
            'limitations' => ['Figures are restated from the analysis; charts and tables in the report remain generated from data.'],
        ];
    }
}
