<?php

namespace App\Modules\Files\Services;

interface VirusScanner
{
    /** @return string|null the threat name, or null when clean */
    public function scan(string $absolutePath): ?string;
}
