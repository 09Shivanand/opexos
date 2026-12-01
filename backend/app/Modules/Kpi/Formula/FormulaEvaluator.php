<?php

namespace App\Modules\Kpi\Formula;

/**
 * Evaluates a parsed formula against computed inputs. Pure arithmetic over floats and lists of
 * floats; null means "not computable" (missing data, division by zero) and propagates.
 */
final class FormulaEvaluator
{
    /**
     * @param  array<string, mixed>  $ast
     * @param  array<string, float|int|list<float>|null>  $vars
     */
    public static function evaluate(array $ast, array $vars): ?float
    {
        $v = self::node($ast, $vars);
        if (is_array($v)) {
            throw new FormulaError('A list needs an aggregate such as avg(), sum() or max()');
        }

        return $v === null || is_nan($v) || is_infinite($v) ? null : $v;
    }

    /**
     * @param  array<string, mixed>  $n
     * @param  array<string, mixed>  $vars
     * @return float|list<float>|null
     */
    private static function node(array $n, array $vars): float|array|null
    {
        if (array_key_exists('num', $n)) {
            return (float) $n['num'];
        }
        if (isset($n['var'])) {
            $v = $vars[$n['var']] ?? null;

            return is_array($v) ? array_map('floatval', $v) : ($v === null ? null : (float) $v);
        }
        if (($n['op'] ?? null) === 'neg') {
            $a = self::scalar(self::node($n['arg'], $vars));

            return $a === null ? null : -$a;
        }
        if (isset($n['op'])) {
            $a = self::scalar(self::node($n['left'], $vars));
            $b = self::scalar(self::node($n['right'], $vars));
            if ($a === null || $b === null) {
                return null;
            }

            return match ($n['op']) {
                '+' => $a + $b,
                '-' => $a - $b,
                '*' => $a * $b,
                '/' => $b == 0.0 ? null : $a / $b,
                '<' => (float) ($a < $b), '<=' => (float) ($a <= $b), '>' => (float) ($a > $b),
                '>=' => (float) ($a >= $b), '==' => (float) (abs($a - $b) < 1e-9), '!=' => (float) (abs($a - $b) >= 1e-9),
            };
        }

        $fn = $n['fn'];
        if ($fn === 'if') {
            $cond = self::scalar(self::node($n['args'][0], $vars));

            return $cond === null ? null : self::node($n['args'][$cond != 0.0 ? 1 : 2], $vars);
        }

        $args = array_map(fn ($a) => self::node($a, $vars), $n['args']);
        if (in_array($fn, ['ratio', 'percentile', 'round', 'abs'], true)) {
            $x = $fn === 'percentile' ? self::flatten([$args[0]]) : self::scalar($args[0]);
            $y = isset($args[1]) ? self::scalar($args[1]) : null;

            return match ($fn) {
                'ratio' => $x === null || $y === null || $y == 0.0 ? null : $x / $y,
                'percentile' => $x === [] || $y === null ? null : self::percentile($x, max(0, min(100, $y))),
                'round' => $x === null ? null : round($x, (int) ($y ?? 0)),
                'abs' => $x === null ? null : abs($x),
            };
        }

        $values = self::flatten($args);
        if ($values === []) {
            return $fn === 'count' || $fn === 'sum' ? 0.0 : null;
        }

        return match ($fn) {
            'sum' => array_sum($values),
            'avg' => array_sum($values) / count($values),
            'min' => min($values),
            'max' => max($values),
            'count' => (float) count($values),
            'median' => self::percentile($values, 50),
            'stddev' => count($values) < 2 ? null : sqrt(array_sum(array_map(fn ($v) => ($v - array_sum($values) / count($values)) ** 2, $values)) / (count($values) - 1)),
        };
    }

    /** @param float|list<float>|null $v */
    private static function scalar(float|array|null $v): ?float
    {
        if (is_array($v)) {
            throw new FormulaError('A list needs an aggregate such as avg(), sum() or max()');
        }

        return $v;
    }

    /** @param list<float|list<float>|null> $args @return list<float> */
    private static function flatten(array $args): array
    {
        $out = [];
        foreach ($args as $a) {
            if (is_array($a)) {
                array_push($out, ...$a);
            } elseif ($a !== null) {
                $out[] = $a;
            }
        }

        return $out;
    }

    /** Linear-interpolated percentile (same method as the analysis module). @param list<float> $values */
    public static function percentile(array $values, float $p): float
    {
        sort($values);
        $rank = ($p / 100) * (count($values) - 1);
        $lo = (int) floor($rank);
        $hi = (int) ceil($rank);

        return $values[$lo] + ($values[$hi] - $values[$lo]) * ($rank - $lo);
    }
}
