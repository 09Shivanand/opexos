<?php

namespace Tests\Unit\Support;

use App\Support\Csv\SafeCsv;
use PHPUnit\Framework\TestCase;

class SafeCsvTest extends TestCase
{
    public function test_formula_cells_are_neutralised_and_numbers_are_not(): void
    {
        foreach (['=1+1', '+SUM(A1)', '-cmd', '@SUM(A1)', "\t=1", "\r=1"] as $v) {
            $this->assertSame("'".$v, SafeCsv::cell($v));
        }
        foreach (['-12.5', '+3', '42', 'Crane busy', '', null, 7, -3.2] as $v) {
            $this->assertSame($v, SafeCsv::cell($v));
        }
    }
}
