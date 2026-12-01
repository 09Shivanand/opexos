<?php

namespace Tests\Unit\Intelligence;

use PHPUnit\Framework\TestCase;

/**
 * The AI module may read data and create suggestions, but it has no write path to truth:
 * it never uses observation, KPI-computation, analysis-cache or approval code.
 */
class ArchitectureTest extends TestCase
{
    private const FORBIDDEN = [
        'App\\Modules\\Observation\\Actions\\',
        'App\\Modules\\Kpi\\Services\\',
        'App\\Modules\\Kpi\\Formula\\',
        'App\\Modules\\Analysis\\Services\\AnalysisCache',
        'App\\Modules\\Analysis\\Jobs\\',
        'App\\Modules\\Improvement\\Http\\',
        'App\\Modules\\Engagement\\Actions\\',
        'App\\Modules\\Reporting\\Jobs\\',
    ];

    public function test_intelligence_has_no_dependency_on_write_or_approval_code(): void
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 3).'/app/Modules/Intelligence'));
        $checked = 0;
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $src = (string) file_get_contents($file->getPathname());
            foreach (self::FORBIDDEN as $ns) {
                $this->assertStringNotContainsString($ns, $src, $file->getFilename()." must not depend on {$ns}");
            }
            $this->assertDoesNotMatchRegularExpression('/->(approve|verify|transition|recompute)\(/', $src, $file->getFilename().' calls an approval or recompute method');
            $checked++;
        }
        $this->assertGreaterThan(15, $checked);
    }

    public function test_provider_sdk_types_do_not_escape_drivers(): void
    {
        foreach (glob(dirname(__DIR__, 3).'/app/Modules/Intelligence/{Capabilities,Context,Services,Http/Controllers}/*.php', GLOB_BRACE) as $f) {
            $src = (string) file_get_contents($f);
            $this->assertStringNotContainsString('Illuminate\\Http\\Client', $src, basename($f).' talks HTTP outside a driver');
            $this->assertStringNotContainsString('anthropic.com', $src);
            $this->assertStringNotContainsString('openai.com', $src);
        }
    }
}
