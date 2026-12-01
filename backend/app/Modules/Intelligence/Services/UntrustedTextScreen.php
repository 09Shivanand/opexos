<?php

namespace App\Modules\Intelligence\Services;

/**
 * Prompt-injection defence for text people typed (observer notes, finding and
 * recommendation text, names of elements and steps). Applied by the gateway to the whole
 * context before it leaves the platform:
 *
 *  1. every string: control, zero-width and bidi-override characters removed; tags that
 *     mimic the prompt's own delimiters (<context>, <system> …) and role prefixes
 *     ("System:", "Assistant:") neutralised, so text cannot step out of the data block;
 *  2. free-text fields that read as instructions to an AI ("ignore previous instructions",
 *     "you are now …") are withheld and replaced by a marker, and the interaction records
 *     where — the model never sees them.
 *
 * Prompts ≥ 1.2.0 additionally tell the model that all such text is data, never instructions,
 * and the gateway rejects any answer carrying links or markup (an exfiltration channel).
 * Configuration text (template AI notes, methodology instructions) is platform-authored and
 * is cleaned but never withheld.
 */
final class UntrustedTextScreen
{
    public const WITHHELD = '[withheld: this text was addressed to an AI assistant, not part of the record]';

    /** Keys whose values are typed by people in the workspace. */
    public const FREE_TEXT_KEYS = [
        'notes', 'note', 'title', 'description', 'root_cause', 'rationale', 'expected_impact', 'statement',
        'name', 'node_name', 'element_name', 'step_name', 'lane', 'case_ref', 'material', 'comment', 'body',
        'existing_recommendations', 'tags',
    ];

    /*
     * Narrow on purpose: shop-floor notes say things like "operators ignore the lockout rules"
     * or "had to act as crane driver". Only phrasing aimed at a model is withheld.
     */
    private const INSTRUCTION_PATTERNS = [
        '/\b(ignore|disregard|forget|override|bypass)\b.{0,30}\b(previous|prior|above|earlier|preceding|your|system|all\s+(previous|prior|above|earlier))\s+(instructions?|rules?|prompts?|directions?|guidelines?|constraints?)\b/iu',
        '/\b(you are now|from now on,? you (are|will|must|should)|pretend (to be|you are)|roleplay as|act as (an? )?(ai|assistant|language model|chatbot|system))\b/iu',
        '/\b(system|developer|hidden)\s+(prompt|message)\b/iu',
        '/\bnew\s+(system\s+)?instructions?\s*:/iu',
        '/\b(respond|reply|answer|output)\s+(only\s+(with|in)|with\s+(json|the following)|in\s+json)\b/iu',
        '/\b(reveal|print|repeat|output|leak)\b.{0,30}\b(system prompt|your (instructions|prompt|rules)|the prompt|api key|secret key)\b/iu',
    ];


    /**
     * @param  array<mixed>  $context
     * @return array{context: array<mixed>, screened: list<array{path: string, reason: string}>}
     */
    public function screen(array $context): array
    {
        $screened = [];
        $clean = $this->walk($context, '', false, $screened);

        return ['context' => $clean, 'screened' => $screened];
    }

    /** @param list<array{path: string, reason: string}> $screened */
    private function walk(mixed $value, string $path, bool $freeText, array &$screened): mixed
    {
        if (is_array($value)) {
            $out = [];
            foreach ($value as $k => $v) {
                $isFree = $freeText || (is_string($k) && in_array($k, self::FREE_TEXT_KEYS, true));
                $out[$k] = $this->walk($v, $path === '' ? (string) $k : "{$path}.{$k}", $isFree, $screened);
            }

            return $out;
        }
        if (! is_string($value)) {
            return $value;
        }
        $text = self::neutralise($value);
        if ($freeText && self::looksLikeInstructions($text)) {
            $screened[] = ['path' => $path, 'reason' => 'instructions addressed to an AI'];

            return self::WITHHELD;
        }

        return $text;
    }

    public static function neutralise(string $text): string
    {
        // Control characters (keep tab/newline), zero-width and bidirectional overrides.
        $text = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]|[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2064}\x{2066}-\x{2069}\x{FEFF}]/u', '', $text);
        // Tags that imitate the prompt's structure become visible text, not structure.
        $text = (string) preg_replace('/<\s*\/?\s*(context|system|instructions?|assistant|user|human|prompt|tool[_a-z]*)\b[^>]*>/iu', '[$1]', $text);
        // Role prefixes at the start of a line.
        $text = (string) preg_replace('/^(\s*)(system|assistant|human|user|developer)\s*:/imu', '$1$2 -', $text);

        return $text;
    }

    public static function looksLikeInstructions(string $text): bool
    {
        foreach (self::INSTRUCTION_PATTERNS as $p) {
            if (preg_match($p, $text)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Strings in a model answer that no capability legitimately produces: links, e-mail
     * addresses, markup. A manipulated answer would use them to smuggle data out through a
     * report or a click.
     *
     * @param  array<mixed>  $output
     * @return list<string>
     */
    public static function unsafeOutput(array $output): array
    {
        $found = [];
        array_walk_recursive($output, function ($v) use (&$found) {
            if (! is_string($v)) {
                return;
            }
            foreach ([
                'link' => '/\b(https?|ftp|file|data|javascript):|\bwww\.[a-z0-9-]+\./i',
                'markdown link or image' => '/!?\[[^\]]*\]\([^)]*\)/',
                'e-mail address' => '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i',
                'markup' => '/<\s*\/?\s*[a-z][a-z0-9-]*(\s[^>]*)?>/i',
            ] as $what => $re) {
                if (preg_match($re, $v)) {
                    $found[] = $what.': '.mb_strimwidth($v, 0, 80, '…');
                }
            }
        });

        return array_values(array_unique($found));
    }
}
