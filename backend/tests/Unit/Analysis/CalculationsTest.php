<?php

namespace Tests\Unit\Analysis;

use App\Modules\Analysis\Calculations\ControlChart;
use App\Modules\Analysis\Calculations\DescriptiveStats;
use App\Modules\Analysis\Calculations\OutlierDetector;
use App\Modules\Analysis\Calculations\ProportionStats;
use App\Modules\Analysis\Calculations\SampleSize;
use App\Modules\Analysis\Calculations\StandardTime;
use App\Modules\Analysis\Calculations\WelchTest;
use PHPUnit\Framework\TestCase;

/** Hand-calculated fixtures; reference values for Welch from scipy.stats.ttest_ind(equal_var=False). */
class CalculationsTest extends TestCase
{
    public function test_descriptive_statistics(): void
    {
        $s = DescriptiveStats::of([2, 4, 4, 4, 5, 5, 7, 9]);
        $this->assertSame(8, $s['n']);
        $this->assertEqualsWithDelta(40, $s['sum'], 1e-9);
        $this->assertEqualsWithDelta(5, $s['mean'], 1e-9);
        $this->assertEqualsWithDelta(4.5, $s['median'], 1e-9);
        $this->assertEqualsWithDelta(sqrt(32 / 7), $s['sd'], 1e-9);
        $this->assertEqualsWithDelta(sqrt(32 / 7) / 5, $s['cv'], 1e-9);
        $this->assertEqualsWithDelta(7, $s['range'], 1e-9);
        $this->assertEqualsWithDelta(3.4, $s['p10'], 1e-9);
        $this->assertEqualsWithDelta(6.9, $s['p85'], 1e-9);
        $this->assertEqualsWithDelta(7.6, $s['p90'], 1e-9);
    }

    public function test_descriptive_edge_cases(): void
    {
        $empty = DescriptiveStats::of([]);
        $this->assertSame(0, $empty['n']);
        $this->assertNull($empty['mean']);
        $this->assertNull($empty['sd']);

        $one = DescriptiveStats::of([42]);
        $this->assertEqualsWithDelta(42, $one['mean'], 1e-9);
        $this->assertEqualsWithDelta(42, $one['p90'], 1e-9);
        $this->assertNull($one['sd'], 'standard deviation is undefined for one value');

        $same = DescriptiveStats::of([7, 7, 7, 7]);
        $this->assertEqualsWithDelta(0, $same['sd'], 1e-12);
        $this->assertEqualsWithDelta(0, $same['cv'], 1e-12);
    }

    public function test_tukey_outliers_are_flagged_not_removed(): void
    {
        $values = ['a' => 10, 'b' => 11, 'c' => 12, 'd' => 12, 'e' => 13, 'f' => 40];
        $r = OutlierDetector::tukey($values);
        $this->assertEqualsWithDelta(11.25, $r['q1'], 1e-9);
        $this->assertEqualsWithDelta(12.75, $r['q3'], 1e-9);
        $this->assertEqualsWithDelta(15.0, $r['upper_fence'], 1e-9);
        $this->assertEqualsWithDelta(9.0, $r['lower_fence'], 1e-9);
        $this->assertSame(['f' => 'high'], $r['outliers']);
        $this->assertCount(6, $values);

        $this->assertSame([], OutlierDetector::tukey(['a' => 1, 'b' => 100, 'c' => 2])['outliers'], 'fewer than 4 values: no fences');
        $this->assertSame([], OutlierDetector::tukey(['a' => 5, 'b' => 5, 'c' => 5, 'd' => 5])['outliers']);
        $this->assertSame([], OutlierDetector::tukey($values, 30)['outliers'], 'a wide k flags nothing');
    }

    public function test_standard_time_chain_with_rating_and_allowance(): void
    {
        $r = StandardTime::compute([['duration_ms' => 60000, 'rating' => 110], ['duration_ms' => 40000, 'rating' => 90]], true, 15);
        $this->assertEqualsWithDelta(50000, $r['observed_ms'], 1e-9);
        $this->assertEqualsWithDelta(100, $r['average_rating'], 1e-9);
        $this->assertEqualsWithDelta(51000, $r['normal_ms'], 1e-9);
        $this->assertEqualsWithDelta(58650, $r['standard_ms'], 1e-9);
        $this->assertSame(2, $r['rated_count']);
    }

    public function test_missing_ratings_count_as_normal_pace_and_are_reported(): void
    {
        $r = StandardTime::compute([['duration_ms' => 60000, 'rating' => 110], ['duration_ms' => 40000, 'rating' => null]], true, 0);
        $this->assertEqualsWithDelta(53000, $r['normal_ms'], 1e-9);
        $this->assertSame(1, $r['rated_count']);
        $this->assertEqualsWithDelta(110, $r['average_rating'], 1e-9);
        $this->assertEqualsWithDelta(53000, $r['standard_ms'], 1e-9);

        $off = StandardTime::compute([['duration_ms' => 60000, 'rating' => 110]], false, 10);
        $this->assertEqualsWithDelta(60000, $off['normal_ms'], 1e-9, 'ratings are ignored when the study does not use them');
        $this->assertEqualsWithDelta(66000, $off['standard_ms'], 1e-9);

        $this->assertNull(StandardTime::compute([], true, 10)['standard_ms']);
    }

    public function test_sample_size_for_time_studies_and_work_sampling(): void
    {
        $r = SampleSize::forMean(10, 100.0, 10.0, 0.05, 0.95);
        $this->assertSame(16, $r['required']);
        $this->assertSame(6, $r['more_needed']);
        $this->assertFalse($r['enough']);

        $this->assertTrue(SampleSize::forMean(20, 100.0, 10.0, 0.05, 0.95)['enough']);
        $this->assertNull(SampleSize::forMean(1, 100.0, null, 0.05, 0.95)['required']);
        $this->assertSame(2, SampleSize::forMean(5, 100.0, 0.0, 0.05, 0.95)['required'], 'no variation: two observations suffice');
        $this->assertSame(385, SampleSize::forProportion(0.5, 0.05, 0.95));
        $this->assertSame(664, SampleSize::forProportion(0.5, 0.05, 0.99));
    }

    public function test_wilson_interval(): void
    {
        $w = ProportionStats::wilson(50, 100);
        $this->assertEqualsWithDelta(0.5, $w['p'], 1e-9);
        $this->assertEqualsWithDelta(0.4038, $w['low'], 1e-4);
        $this->assertEqualsWithDelta(0.5962, $w['high'], 1e-4);

        $zero = ProportionStats::wilson(0, 20);
        $this->assertEqualsWithDelta(0.0, $zero['low'], 1e-12);
        $this->assertGreaterThan(0.1, $zero['high'], 'Wilson never claims certainty from a small sample');
        $this->assertNull(ProportionStats::wilson(0, 0)['p']);
    }

    public function test_welch_t_test_matches_reference_values(): void
    {
        $a = [27.5, 21.0, 19.0, 23.6, 17.0, 17.9, 16.9, 20.1, 21.9, 22.6, 23.1, 19.6, 19.0, 21.7, 21.4];
        $b = [27.1, 22.0, 20.8, 23.4, 23.4, 23.5, 25.8, 22.0, 24.8, 20.2, 21.9, 22.1, 22.9, 20.5, 24.4];
        $r = WelchTest::compare($a, $b);
        $this->assertEqualsWithDelta(-2.455356, $r['t'], 1e-5);
        $this->assertEqualsWithDelta(24.98853, $r['df'], 1e-4);
        $this->assertEqualsWithDelta(0.021378, $r['p'], 1e-5);
        $this->assertStringContainsString('likely real', $r['verdict']);

        $this->assertEqualsWithDelta(0.1019395, WelchTest::twoSidedP(2.0, 5), 1e-6);
        $small = WelchTest::compare([1, 2, 3], [4, 5, 6, 7, 8]);
        $this->assertFalse($small['comparable']);
        $this->assertNull($small['p']);
    }

    public function test_individuals_control_chart(): void
    {
        $r = ControlChart::individuals([10, 12, 11, 13, 12]);
        $this->assertEqualsWithDelta(11.6, $r['mean'], 1e-9);
        $this->assertEqualsWithDelta(1.5, $r['mr_bar'], 1e-9); // (2+1+2+1)/4
        $this->assertEqualsWithDelta(11.6 + 2.66 * 1.5, $r['ucl'], 1e-9);
        $this->assertSame([], $r['out_of_control']);
        $this->assertSame([5], ControlChart::individuals([10, 10, 11, 10, 11, 30])['out_of_control']);
    }

    public function test_rating_and_allowance_methods(): void
    {
        $obs = [['duration_ms' => 60000, 'rating' => 120], ['duration_ms' => 40000, 'rating' => null]];

        $fixed = StandardTime::computeWith($obs, 'none', 100, 'fixed_seconds', 6);
        $this->assertEqualsWithDelta(50000, $fixed['normal_ms'], 1e-9);
        $this->assertEqualsWithDelta(6000, $fixed['allowance_ms'], 1e-9);
        $this->assertEqualsWithDelta(56000, $fixed['standard_ms'], 1e-9, 'standard = normal + fixed allowance');

        $study = StandardTime::computeWith($obs, 'study_level', 90, 'percent', 10);
        $this->assertEqualsWithDelta(45000, $study['normal_ms'], 1e-9, 'one rating for the study ignores per-row ratings');
        $this->assertEqualsWithDelta(49500, $study['standard_ms'], 1e-9);
        $this->assertSame(2, $study['rated_count']);

        $per = StandardTime::computeWith($obs, 'per_observation', 100, 'none', 0);
        $this->assertEqualsWithDelta(56000, $per['normal_ms'], 1e-9); // (72000 + 40000) / 2
        $this->assertEqualsWithDelta(56000, $per['standard_ms'], 1e-9);
    }

    public function test_opportunity_formulas(): void
    {
        $l = \App\Modules\Improvement\Services\OpportunityCalculator::compute('labour', ['time_saved_s' => 90, 'occurrences_per_year' => 4000, 'labour_cost_per_hour' => 450], 'INR');
        $this->assertEqualsWithDelta(45000.0, $l['value'], 1e-9);
        $this->assertSame('INR/year', $l['unit']);
        $this->assertStringContainsString('90 s saved × 4,000 times a year', $l['basis']);
        $this->assertEqualsWithDelta(100.0, \App\Modules\Improvement\Services\OpportunityCalculator::compute('time', ['time_saved_s' => 90, 'occurrences_per_year' => 4000], null)['value'], 1e-9);
        $this->assertEqualsWithDelta(240000.0, \App\Modules\Improvement\Services\OpportunityCalculator::compute('capacity', ['extra_units_per_year' => 1200, 'margin_per_unit' => 200], 'EUR')['value'], 1e-9);
        $this->expectExceptionMessage('inputs.occurrences_per_year|');
        \App\Modules\Improvement\Services\OpportunityCalculator::compute('labour', ['time_saved_s' => 90], 'INR');
    }
}
