<?php

namespace Tests\Unit\Intelligence;

use App\Modules\Intelligence\Services\GroundingValidator;
use PHPUnit\Framework\TestCase;

class GroundingValidatorTest extends TestCase
{
    private const CONTEXT = ['metrics' => [['ref' => 'cycle:stats.mean_s', 'value' => 384.25], ['ref' => 'value:split.va.share', 'value' => 0.3216], ['ref' => 'delays', 'value' => 1182]],
        'elements' => [['code' => 'RC-03', 'mean_s' => 123.5]]];

    public function test_numbers_from_the_context_pass_within_their_rounding(): void
    {
        $v = new GroundingValidator;
        $this->assertSame([], $v->ungrounded(['text' => 'The cycle took 384 s (384.3 s precisely) and RC-03 averaged 123.5 s.'], self::CONTEXT));
        $this->assertSame([], $v->ungrounded(['text' => 'Value-adding work was 32 % (32.2 %) of observed time, 1,182 s were lost.'], self::CONTEXT));
        $this->assertSame([], $v->ungrounded(['text' => 'Two options: first, three steps.', 'n' => ['Step 1 then step 2']], self::CONTEXT), 'small counting numbers are free');
    }

    public function test_invented_numbers_are_rejected(): void
    {
        $v = new GroundingValidator;
        $this->assertSame(['45'], $v->ungrounded(['text' => 'Waiting is 45 % of the cycle.'], self::CONTEXT));
        $this->assertSame(['384.9'], $v->ungrounded(['text' => 'The cycle took 384.9 s.'], self::CONTEXT), 'more precision than the data must still match');
        $this->assertSame(['20'], $v->ungrounded(['nested' => [['why' => 'Save 20 minutes a shift']]], self::CONTEXT));
    }

    public function test_identifiers_and_references_are_not_read_as_figures(): void
    {
        $v = new GroundingValidator;
        $this->assertSame([], $v->ungrounded(['evidence_refs' => ['kpi_value:018f-77'], 'pattern_id' => '0190-1234', 'value_code' => 'step_99'], self::CONTEXT));
    }
}
