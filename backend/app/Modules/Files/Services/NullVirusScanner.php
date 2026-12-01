<?php

namespace App\Modules\Files\Services;

/** Used when no scanner is configured (development). Production sets FILES_VIRUS_SCANNER=clamav. */
final class NullVirusScanner implements VirusScanner
{
    public function scan(string $absolutePath): ?string
    {
        return null;
    }
}
