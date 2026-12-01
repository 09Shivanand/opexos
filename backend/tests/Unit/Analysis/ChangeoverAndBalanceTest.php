<?php

namespace Tests\Unit\Analysis;

use App\Modules\Analysis\Calculations\LineBalance;
use App\Modules\Analysis\Calculations\Smed;
use PHPUnit\Framework\TestCase;

/** Hand-calculated fixtures for the SMED and line-balancing calculations. */
class ChangeoverAndBalanceTest extends TestCase
{
    private static function el(string $key, float $s, ?string $type, string $action = 'keep', ?float $pct = null): array
    {
        return ['key' => $key, 'code' => strtoupper($key), 'name' => "Element {$key}", 'per_changeover_s' => $s, 'type' => $type, 'action' => $action, 'reduction_pct' => $pct];
    }

    public function test_smed_current_and_proposed_split(): void
    {
        $r = Smed::compute([
            self::el('a', 600, 'internal', 'externalize'),
            self::el('b', 300, 'internal', 'reduce', 50),
            self::el('c', 200, 'external'),
            self::el('d', 100, null, 'eliminate'),
            self::el('e', 50, 'internal'),
        ]);

        $this->assertEquals(['internal_s' => 1050.0, 'external_s' => 200.0, 'total_s' => 1250.0], $r['current']);
        $this->assertEquals(['internal_s' => 200.0, 'external_s' => 800.0, 'total_s' => 1000.0], $r['proposed']);
        $this->assertEqualsWithDelta(850, $r['internal_reduction_s'], 1e-9);
        $this->assertEqualsWithDelta(0.8095, $r['internal_reduction_share'], 1e-4);
        $this->assertEquals(['externalize' => 600.0, 'eliminate' => 100.0, 'reduce' => 150.0], $r['by_action']);
        $this->assertSame(['d'], $r['unclassified']);

        $d = $r['elements'][3];
        $this->assertNull($d['type']);
        $this->assertSame('internal', $d['counted_as']);
        $this->assertEqualsWithDelta(100, $d['internal_saving_s'], 1e-9);
    }

    public function test_smed_ignores_meaningless_actions(): void
    {
        $r = Smed::compute([
            self::el('x', 120, 'external', 'externalize'),   // already external
            self::el('y', 80, 'internal', 'bogus'),
            self::el('z', 40, 'internal', 'reduce', 250),     // clamped to 100 %
        ]);
        $this->assertSame('keep', $r['elements'][0]['action']);
        $this->assertSame('keep', $r['elements'][1]['action']);
        $this->assertEqualsWithDelta(100, $r['elements'][2]['reduction_pct'], 1e-9);
        $this->assertEqualsWithDelta(80, $r['proposed']['internal_s'], 1e-9);
        $this->assertEqualsWithDelta(120, $r['proposed']['external_s'], 1e-9);
        $this->assertNull(Smed::compute([])['internal_reduction_share']);
    }

    public function test_smed_annual_value(): void
    {
        $a = Smed::annual(850, 200, 120);
        $this->assertEqualsWithDelta(47.2, $a['hours_freed_per_year'], 1e-9);
        $this->assertEqualsWithDelta(5666.67, $a['value_per_year'], 1e-2);
        $this->assertNull(Smed::annual(850, null, 120)['hours_freed_per_year']);
        $this->assertNull(Smed::annual(850, 200, null)['value_per_year']);
    }

    /** @return list<array<string, mixed>> */
    private static function tasks(array $stations = []): array
    {
        $times = ['a' => 40, 'b' => 30, 'c' => 25, 'd' => 20, 'e' => 15, 'f' => 10];
        $out = [];
        $i = 0;
        foreach ($times as $k => $t) {
            $out[] = ['key' => $k, 'code' => strtoupper($k), 'name' => "Task {$k}", 'time_s' => $t, 'station' => $stations[$k] ?? null, 'order' => $i++];
        }

        return $out;
    }

    public function test_takt(): void
    {
        $this->assertEqualsWithDelta(50, LineBalance::takt(450, 540, null), 1e-9);
        $this->assertEqualsWithDelta(60, LineBalance::takt(null, null, 60), 1e-9);
        $this->assertEqualsWithDelta(60, LineBalance::takt(450, null, 60), 1e-9);
        $this->assertNull(LineBalance::takt(null, null, null));
    }

    public function test_current_assignment_metrics(): void
    {
        $r = LineBalance::compute(self::tasks(['a' => 'S1', 'b' => 'S1', 'c' => 'S2', 'd' => 'S2']),
            [['code' => 'S1', 'name' => 'One'], ['code' => 'S2', 'name' => 'Two']], 50.0);

        $this->assertEqualsWithDelta(140, $r['work_content_s'], 1e-9);
        $this->assertSame(3, $r['min_stations']);
        $this->assertSame(['E', 'F'], array_column($r['unassigned'], 'code'));
        $this->assertEqualsWithDelta(70, $r['stations'][0]['load_s'], 1e-9);
        $this->assertTrue($r['stations'][0]['over_takt']);
        $this->assertEqualsWithDelta(5, $r['stations'][1]['idle_s'], 1e-9);

        $m = $r['current'];
        $this->assertSame(2, $m['stations']);
        $this->assertSame('S1', $m['bottleneck']);
        $this->assertEqualsWithDelta(70, $m['cycle_time_s'], 1e-9);
        $this->assertEqualsWithDelta(115 / 140, $m['efficiency'], 1e-4);
        $this->assertEqualsWithDelta(25, $m['smoothness_index'], 1e-9);
        $this->assertEqualsWithDelta(51.43, $m['capacity_per_hour'], 1e-2);
        $this->assertFalse($m['meets_takt']);
    }

    public function test_largest_candidate_rule_without_precedence(): void
    {
        $p = LineBalance::compute(self::tasks(), [], 50.0, 'free')['proposal'];
        $this->assertSame([['A', 'F'], ['B', 'D'], ['C', 'E']], array_map(fn ($s) => array_column($s['tasks'], 'code'), $p['stations']));
        $this->assertSame(3, $p['metrics']['stations']);
        $this->assertEqualsWithDelta(140 / 150, $p['metrics']['efficiency'], 1e-4);
        $this->assertEqualsWithDelta(10, $p['metrics']['smoothness_index'], 1e-9);
        $this->assertTrue($p['metrics']['meets_takt']);
    }

    public function test_largest_candidate_rule_respects_sequence(): void
    {
        $p = LineBalance::compute(self::tasks(), [], 50.0, 'sequence')['proposal'];
        $this->assertSame([['A'], ['B'], ['C', 'D'], ['E', 'F']], array_map(fn ($s) => array_column($s['tasks'], 'code'), $p['stations']));

        // Custom: f needs a, everything else free.
        $c = LineBalance::compute(self::tasks(), [], 50.0, 'custom', ['f' => ['a'], 'd' => ['b']])['proposal'];
        foreach ($c['stations'] as $i => $s) {
            if (in_array('F', array_column($s['tasks'], 'code'), true)) {
                $fStation = $i;
            }
            if (in_array('A', array_column($s['tasks'], 'code'), true)) {
                $aStation = $i;
            }
        }
        $this->assertLessThanOrEqual($fStation, $aStation);
        $this->assertSame([], $c['unplaced']);

        // A precedence cycle cannot be balanced: those tasks are reported, not looped on.
        $cyc = LineBalance::compute(self::tasks(), [], 50.0, 'custom', ['a' => ['b'], 'b' => ['a']])['proposal'];
        $this->assertEqualsCanonicalizing(['a', 'b'], $cyc['unplaced']);
        $this->assertSame(4, count(array_merge(...array_map(fn ($s) => $s['tasks'], $cyc['stations']))));
    }

    public function test_task_longer_than_takt_is_isolated_and_flagged(): void
    {
        $tasks = self::tasks();
        $tasks[0]['time_s'] = 60;
        $r = LineBalance::compute($tasks, [], 50.0, 'free');
        $withA = array_values(array_filter($r['proposal']['stations'], fn ($s) => in_array('A', array_column($s['tasks'], 'code'), true)))[0];
        $this->assertSame(['A'], array_column($withA['tasks'], 'code'));
        $this->assertTrue($withA['over_takt']);
        $this->assertSame(1, count(array_filter($r['proposal']['stations'], fn ($s) => $s['over_takt'])));
        $this->assertFalse($r['proposal']['metrics']['meets_takt']);
        $this->assertNull(LineBalance::compute($tasks, [], null)['proposal']);
    }
}
