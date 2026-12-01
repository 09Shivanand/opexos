<?php

namespace App\Modules\Reporting\Sections;

use App\Modules\Reporting\Document\ReportContext;

/** Printed only when a person has written and approved a conclusion. */
final class ConclusionSection extends Section
{
    public function type(): string
    {
        return 'conclusion';
    }

    public function title(ReportContext $c): string
    {
        return 'Conclusion';
    }

    protected function blocks(ReportContext $c): ?array
    {
        $text = $c->narrative('conclusion');

        return $text ? array_map(fn ($p) => self::p(trim($p)), preg_split('/\n{2,}/', trim($text))) : null;
    }
}
