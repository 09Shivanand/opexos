<?php

namespace App\Modules\Analysis\Calculations;

/**
 * Welch's unequal-variance t-test (two-sided) with a plain-language verdict.
 * p-value from the Student t distribution via the regularised incomplete beta function.
 */
final class WelchTest
{
    public const MIN_GROUP = 5;

    /**
     * @param  list<float>  $a
     * @param  list<float>  $b
     * @return array{t: float|null, df: float|null, p: float|null, verdict: string, comparable: bool}
     */
    public static function compare(array $a, array $b): array
    {
        $na = count($a);
        $nb = count($b);
        if ($na < self::MIN_GROUP || $nb < self::MIN_GROUP) {
            return ['t' => null, 'df' => null, 'p' => null, 'verdict' => 'Too few observations to compare reliably (at least '.self::MIN_GROUP.' per group).', 'comparable' => false];
        }
        $sa = DescriptiveStats::of($a);
        $sb = DescriptiveStats::of($b);
        $va = ($sa['sd'] ** 2) / $na;
        $vb = ($sb['sd'] ** 2) / $nb;
        if ($va + $vb == 0.0) {
            $same = $sa['mean'] == $sb['mean'];

            return ['t' => null, 'df' => null, 'p' => $same ? 1.0 : 0.0, 'verdict' => $same ? 'No difference.' : 'The difference is consistent in every observation.', 'comparable' => true];
        }
        $t = ($sa['mean'] - $sb['mean']) / sqrt($va + $vb);
        $df = ($va + $vb) ** 2 / (($va ** 2) / ($na - 1) + ($vb ** 2) / ($nb - 1));
        $p = self::twoSidedP($t, $df);

        $verdict = match (true) {
            $p < 0.01 => 'The difference is very likely real (p < 0.01).',
            $p < 0.05 => 'The difference is likely real (p < 0.05).',
            $p < 0.10 => 'There may be a difference, but it could still be chance (p < 0.10).',
            default => 'The difference could easily be chance.',
        };

        return ['t' => $t, 'df' => $df, 'p' => $p, 'verdict' => $verdict, 'comparable' => true];
    }

    public static function twoSidedP(float $t, float $df): float
    {
        $x = $df / ($df + $t * $t);

        return min(1.0, max(0.0, self::incompleteBeta($x, $df / 2, 0.5)));
    }

    /** Regularised incomplete beta I_x(a, b) by continued fraction (Numerical Recipes betacf). */
    public static function incompleteBeta(float $x, float $a, float $b): float
    {
        if ($x <= 0) {
            return 0.0;
        }
        if ($x >= 1) {
            return 1.0;
        }
        $lnBeta = self::lgamma($a + $b) - self::lgamma($a) - self::lgamma($b);
        $front = exp($lnBeta + $a * log($x) + $b * log(1 - $x));
        if ($x < ($a + 1) / ($a + $b + 2)) {
            return $front * self::cf($x, $a, $b) / $a;
        }

        return 1 - $front * self::cf(1 - $x, $b, $a) / $b;
    }

    private static function cf(float $x, float $a, float $b): float
    {
        $tiny = 1e-30;
        $qab = $a + $b;
        $qap = $a + 1;
        $qam = $a - 1;
        $c = 1.0;
        $d = 1 - $qab * $x / $qap;
        $d = abs($d) < $tiny ? $tiny : $d;
        $d = 1 / $d;
        $h = $d;
        for ($m = 1; $m <= 200; $m++) {
            $m2 = 2 * $m;
            $aa = $m * ($b - $m) * $x / (($qam + $m2) * ($a + $m2));
            $d = 1 + $aa * $d;
            $d = abs($d) < $tiny ? $tiny : $d;
            $c = 1 + $aa / $c;
            $c = abs($c) < $tiny ? $tiny : $c;
            $d = 1 / $d;
            $h *= $d * $c;
            $aa = -($a + $m) * ($qab + $m) * $x / (($a + $m2) * ($qap + $m2));
            $d = 1 + $aa * $d;
            $d = abs($d) < $tiny ? $tiny : $d;
            $c = 1 + $aa / $c;
            $c = abs($c) < $tiny ? $tiny : $c;
            $d = 1 / $d;
            $del = $d * $c;
            $h *= $del;
            if (abs($del - 1) < 3e-12) {
                break;
            }
        }

        return $h;
    }

    /** Lanczos approximation of ln Γ(x). */
    public static function lgamma(float $x): float
    {
        $g = [76.18009172947146, -86.50532032941677, 24.01409824083091, -1.231739572450155, 0.1208650973866179e-2, -0.5395239384953e-5];
        $y = $x;
        $tmp = $x + 5.5;
        $tmp -= ($x + 0.5) * log($tmp);
        $ser = 1.000000000190015;
        foreach ($g as $c) {
            $ser += $c / ++$y;
        }

        return -$tmp + log(2.5066282746310005 * $ser / $x);
    }
}
