<?php

namespace Tests\Unit;

use App\Modules\Organization\Models\OrgLevelType;
use PHPUnit\Framework\TestCase;

class OrgLevelTypeTest extends TestCase
{
    public function test_placement_rules(): void
    {
        $site = new OrgLevelType(['code' => 'site', 'name' => 'Site', 'allows_root' => true, 'allowed_parent_codes' => ['region']]);
        $region = new OrgLevelType(['code' => 'region', 'name' => 'Region', 'allows_root' => true, 'allowed_parent_codes' => []]);
        $line = new OrgLevelType(['code' => 'line', 'name' => 'Line', 'allows_root' => false, 'allowed_parent_codes' => ['plant']]);

        $this->assertTrue($site->canBeChildOf(null));
        $this->assertTrue($site->canBeChildOf($region));
        $this->assertFalse($line->canBeChildOf(null));
        $this->assertFalse($line->canBeChildOf($site));
    }
}
