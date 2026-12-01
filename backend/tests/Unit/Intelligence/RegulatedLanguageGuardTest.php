<?php

namespace Tests\Unit\Intelligence;

use App\Modules\Intelligence\Services\RegulatedLanguageGuard;
use PHPUnit\Framework\TestCase;

class RegulatedLanguageGuardTest extends TestCase
{
    public function test_verdicts_are_flagged_and_review_framing_passes(): void
    {
        $g = new RegulatedLanguageGuard;
        $bad = $g->violations(['findings' => [
            ['title' => 'Line clearance is non-compliant.', 'description' => 'Operators violated the SOP. The area is unsafe.'],
            ['title' => 'Release the batch once the IPC passes.'],
            ['title' => 'This step fails GMP requirements.'],
        ]]);
        $this->assertCount(5, $bad);

        $this->assertSame([], $g->violations(['findings' => [
            ['title' => 'Potential observation for review: line clearance may not follow the SOP; confirm with QA.'],
            ['title' => 'Waiting share is 31 % of cycle time.', 'description' => 'Changeover parts are fetched from stores.'],
            ['code' => 'NON-COMPLIANT-01', 'evidence_ref' => 'unsafe:abc'],
        ]]));
    }
}
