<?php

namespace App\Modules\Intelligence\Services;

/**
 * Rejects AI output that states a number the context did not contain. Every figure must be
 * a context value (or that share expressed in percent), within the rounding the output used:
 * "32 %" matches 0.3216, "6.4 min" does not match anything and is rejected.
 * Small counting words in prose ("two options", "step 1") are allowed up to 5.
 */
final class GroundingValidator
{
    public const FREE = 5;

    /** @return list<string> numbers that are not grounded */
    public function ungrounded(array $output, array $context): array
    {
        $known = [];
        // Figures in the context: every value except identifiers (ids, refs, UUIDs inside text).
        $contextText = '';
        array_walk_recursive($context, function ($v, $k) use (&$contextText) {
            if (is_string($k) && preg_match('/(^|_)(id|ids|ref|refs)$/', $k)) {
                return;
            }
            $contextText .= ' '.(is_bool($v) ? '' : (string) $v);
        });
        foreach (self::numbers($contextText) as $n) {
            $known[] = $n;
            if (abs($n) <= 1.0) {
                $known[] = $n * 100;
            }
        }
        $bad = [];
        foreach (self::strings($output) as $text) {
            foreach (self::numbersWithPrecision($text) as [$value, $decimals, $raw]) {
                if (abs($value) <= self::FREE && $decimals === 0) {
                    continue;
                }
                $tolerance = 0.5 * 10 ** (-$decimals) + 1e-9;
                $ok = false;
                foreach ($known as $k) {
                    if (abs($k - $value) <= $tolerance) {
                        $ok = true;
                        break;
                    }
                }
                if (! $ok) {
                    $bad[] = $raw;
                }
            }
        }

        return array_values(array_unique($bad));
    }

    /** @return list<string> every string value in the output, except identifiers and references */
    private static function strings(mixed $v, string $key = ''): array
    {
        if (is_string($v)) {
            return preg_match('/(^|_)(id|ids|ref|refs|code|codes)$/', $key) ? [] : [$v];
        }
        if (! is_array($v)) {
            return [];
        }
        $out = [];
        foreach ($v as $k => $item) {
            $childKey = is_string($k) ? $k : $key;
            if (preg_match('/(^|_)(id|ids|ref|refs|code|codes)$/', $childKey)) {
                continue;
            }
            array_push($out, ...self::strings($item, $childKey));
        }

        return $out;
    }

    /** @return list<float> */
    private static function numbers(string $text): array
    {
        return array_map(fn ($x) => $x[0], self::numbersWithPrecision($text));
    }

    /** @return list<array{0: float, 1: int, 2: string}> value, decimals, raw */
    private static function numbersWithPrecision(string $text): array
    {
        // Thousands separators ("1,182") are joined; identifiers like RC-02 still yield 2,
        // which the context contains wherever the code appears.
        $text = preg_replace('/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i', ' ', $text);
        $text = preg_replace('/(?<=\d),(?=\d{3}\b)/', '', (string) $text);
        preg_match_all('/(?<![\d.])\d+(?:\.(\d+))?/', (string) $text, $m, PREG_SET_ORDER);

        return array_map(fn ($x) => [(float) $x[0], isset($x[1]) ? strlen($x[1]) : 0, $x[0]], $m);
    }
}
