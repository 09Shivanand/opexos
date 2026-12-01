<?php

namespace Tests\Unit\Kpi;

use App\Modules\Kpi\Formula\FormulaError;
use App\Modules\Kpi\Formula\FormulaEvaluator;
use App\Modules\Kpi\Formula\FormulaParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FormulaTest extends TestCase
{
    private const VARS = ['va_time' => 30, 'observed_time' => 60, 'cycle_time' => 12, 'wait_time' => 0, 'durations' => [1, 2, 3, 4, 5, 6, 7, 8, 9, 10], 'cycle_times' => []];

    public static function formulas(): array
    {
        return [
            ['ratio(va_time, observed_time) * 100', 50.0],
            ['(observed_time - va_time) / observed_time', 0.5],
            ['-cycle_time + 2 * 3', -6.0],
            ['if(cycle_time > 10, 1, 2)', 1.0],
            ['if(cycle_time <= 10, 1, 2)', 2.0],
            ['percentile(durations, 90)', 9.1],
            ['median(durations)', 5.5],
            ['round(stddev(durations), 3)', 3.028],
            ['max(durations) - min(durations)', 9.0],
            ['count(durations)', 10.0],
            ['sum(1, 2, 3)', 6.0],
            ['abs(-4.5)', 4.5],
        ];
    }

    #[DataProvider('formulas')]
    public function test_evaluates(string $formula, float $expected): void
    {
        $this->assertEqualsWithDelta($expected, FormulaEvaluator::evaluate(FormulaParser::parse($formula), self::VARS), 1e-9);
    }

    public function test_division_by_zero_and_missing_data_give_null_not_errors(): void
    {
        $this->assertNull(FormulaEvaluator::evaluate(FormulaParser::parse('1 / 0'), []));
        $this->assertNull(FormulaEvaluator::evaluate(FormulaParser::parse('ratio(va_time, wait_time)'), self::VARS));
        $this->assertNull(FormulaEvaluator::evaluate(FormulaParser::parse('avg(cycle_times)'), self::VARS), 'empty series');
        $this->assertNull(FormulaEvaluator::evaluate(FormulaParser::parse('cycle_time + 1'), ['cycle_time' => null]));
    }

    public static function invalid(): array
    {
        return [
            ['wait + 1', 'Unknown variable “wait”', 1],
            ['cycle_time ** 2', 'Unexpected “*”', 13],
            ['system("ls")', 'not allowed', 8],
            ['ratio(1)', 'takes 2 argument', 1],
            ['avg(cycle_times', 'before the end of the formula', 16],
            ['exec(1)', 'Unknown function', 1],
            ['durations', 'aggregate', null],
        ];
    }

    #[DataProvider('invalid')]
    public function test_reports_errors_with_position(string $formula, string $message, ?int $column): void
    {
        try {
            FormulaEvaluator::evaluate(FormulaParser::parse($formula), self::VARS);
            $this->fail("“{$formula}” should be rejected");
        } catch (FormulaError $e) {
            $this->assertStringContainsString($message, $e->getMessage());
            $this->assertSame($column, $e->column);
        }
    }

    /** Random token soup never executes code or crashes: it parses, or fails with a FormulaError. */
    public function test_fuzz_random_input_is_contained(): void
    {
        mt_srand(20261004);
        $alphabet = ['(', ')', ',', '+', '-', '*', '/', '<', '>', '=', '!', ' ', '1', '0.5', 'va_time', 'durations', 'avg', 'if', 'ratio', 'percentile',
            'round', '$', ';', '`', '"', "'", '\\', 'phpinfo', 'exit', '[', ']', '{', '}', '.', 'e', '9e999', ':', '?', '&', '|', "\0", "\n"];
        for ($i = 0; $i < 3000; $i++) {
            $s = '';
            for ($j = 0, $len = mt_rand(1, 25); $j < $len; $j++) {
                $s .= $alphabet[array_rand($alphabet)];
            }
            try {
                $v = FormulaEvaluator::evaluate(FormulaParser::parse($s), self::VARS);
                $this->assertTrue($v === null || is_finite($v));
            } catch (FormulaError) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_deep_nesting_is_refused(): void
    {
        $this->expectException(FormulaError::class);
        FormulaParser::parse(str_repeat('(', 200).'1'.str_repeat(')', 200));
    }
}
