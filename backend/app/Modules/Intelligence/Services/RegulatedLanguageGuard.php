<?php

namespace App\Modules\Intelligence\Services;

/**
 * For industry templates flagged "regulated" (life sciences, process safety, care) AI must not issue
 * verdicts on safety, GMP or regulatory compliance, product release or medical matters.
 * A sentence that touches those topics is accepted only when framed as a potential
 * observation for review; otherwise the whole output is rejected and logged.
 */
final class RegulatedLanguageGuard
{
    private const VERDICTS = [
        '/\b(is|are|was|were|be|being)\s+(un)?safe\b/i',
        '/\bunsafe\b/i',
        '/\b(non-?compliant|not\s+compliant|non-?conform\w*)\b/i',
        '/\b(violat\w+|breach\w*)\b/i',
        '/\b(fails?|failed|failing)\s+(gmp|compliance|regulat\w+|validation|audit)\b/i',
        '/\bgmp\s+(deviation|violation|breach|failure|non-?compliance)\b/i',
        '/\b(release|reject|quarantine)\s+(the\s+|this\s+)?(batch|lot|product)\b/i',
        '/\b(process\s+safety|hazardous|dangerous)\b/i',
        '/\b(diagnos\w+|clinically|medical(ly)?\s+(necessary|advice|decision))\b/i',
    ];

    private const REVIEW_FRAMING = '/\b(potential|possible|may|might|could|for review|to be reviewed|review by|confirm with)\b/i';

    /** @return list<string> sentences that state a regulated verdict */
    public function violations(array $output): array
    {
        $bad = [];
        array_walk_recursive($output, function ($v, $k) use (&$bad) {
            if (! is_string($v) || (is_string($k) && preg_match('/(^|_)(id|ids|ref|refs|code|codes)$/', $k))) {
                return;
            }
            foreach (preg_split('/(?<=[.!?])\s+/', $v) as $sentence) {
                foreach (self::VERDICTS as $re) {
                    if (preg_match($re, $sentence) && ! preg_match(self::REVIEW_FRAMING, $sentence)) {
                        $bad[] = mb_strimwidth(trim($sentence), 0, 200, '…');
                        break;
                    }
                }
            }
        });

        return array_values(array_unique($bad));
    }
}
