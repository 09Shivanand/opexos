<?php

namespace Tests\Unit\Analysis;

use App\Modules\Analysis\Calculations\Oee;
use PHPUnit\Framework\TestCase;

/**
 * Hand-calculated shift: 480 min observed, 30 min planned break, 45 min breakdown, 15 min setup,
 * 20 min minor stops; ideal 1.0 s/unit; 19 000 good + 1 000 reject.
 *   PPT 450 min = 27 000 s · run 390 min = 23 400 s → A = 0.8667
 *   ideal time 20 000 s → P = 0.8547 · Q = 0.95 · OEE = 0.7037 (= 19 000 ÷ 27 000)
 */
class OeeTest extends TestCase
{
    private const SHIFT = ['running' => 22200, 'planned_stop' => 1800, 'breakdown' => 2700, 'setup' => 900, 'minor_stop' => 1200];

    public function test_availability_performance_quality(): void
    {
        $r = Oee::compute(self::SHIFT, 19000, 1000, 1.0);
        $this->assertEqualsWithDelta(28800, $r['observed_s'], 1e-9);
        $this->assertEqualsWithDelta(27000, $r['planned_production_s'], 1e-9);
        $this->assertEqualsWithDelta(23400, $r['run_s'], 1e-9);
        $this->assertEqualsWithDelta(23400 / 27000, $r['availability'], 1e-4);
        $this->assertEqualsWithDelta(20000 / 23400, $r['performance'], 1e-4);
        $this->assertEqualsWithDelta(0.95, $r['quality'], 1e-9);
        $this->assertEqualsWithDelta(19000 / 27000, $r['oee'], 1e-4);
        $this->assertEqualsWithDelta(19000 / 28800, $r['teep'], 1e-4);
        $this->assertFalse($r['performance_above_one']);
    }

    public function test_loss_waterfall_adds_back_to_observed_time(): void
    {
        $l = Oee::compute(self::SHIFT, 19000, 1000, 1.0)['losses'];
        $this->assertEqualsWithDelta(1800, $l['planned_stops_s'], 1e-9);
        $this->assertEqualsWithDelta(23400 - 1200 - 20000, $l['reduced_speed_s'], 1e-9);
        $this->assertEqualsWithDelta(1000, $l['defects_s'], 1e-9);
        $this->assertEqualsWithDelta(19000, $l['fully_productive_s'], 1e-9);
        $this->assertEqualsWithDelta(28800, array_sum($l), 1e-6);
    }

    public function test_missing_inputs_give_no_figure_instead_of_zero(): void
    {
        $noIdeal = Oee::compute(self::SHIFT, 19000, 1000, null);
        $this->assertNotNull($noIdeal['availability']);
        $this->assertNull($noIdeal['performance']);
        $this->assertNull($noIdeal['oee']);
        $this->assertNull($noIdeal['losses']);
        $this->assertNull(Oee::compute(self::SHIFT, 0, 0, 1.0)['quality']);
        $this->assertNull(Oee::compute(['planned_stop' => 600], 0, 0, 1.0)['availability']);
        // An optimistic ideal cycle shows up as performance above 100 % and a negative speed loss.
        $fast = Oee::compute(self::SHIFT, 19000, 1000, 1.5);
        $this->assertTrue($fast['performance_above_one']);
        $this->assertLessThan(0, $fast['losses']['reduced_speed_s']);
    }

    public function test_reliability_and_ideal_cycle(): void
    {
        $r = Oee::reliability([1200, 1500], 23400);
        $this->assertSame(2, $r['breakdowns']);
        $this->assertEqualsWithDelta(1350, $r['mttr_s'], 1e-9);
        $this->assertEqualsWithDelta(11700, $r['mtbf_s'], 1e-9);
        $this->assertNull(Oee::reliability([], 23400)['mtbf_s']);
        $this->assertEqualsWithDelta(1.2, Oee::idealCycle(null, 3000), 1e-9);
        $this->assertEqualsWithDelta(2.0, Oee::idealCycle(2.0, 3000), 1e-9);
        $this->assertNull(Oee::idealCycle(null, null));
    }
}
