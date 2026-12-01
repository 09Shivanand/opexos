<?php

namespace App\Support\Logging;

use Illuminate\Log\Logger;

/** Logging channel tap: attaches ContextProcessor to any driver (single, daily, stderr, json …). */
final class AddContext
{
    public function __invoke(Logger $logger): void
    {
        $logger->getLogger()->pushProcessor(new ContextProcessor);
    }
}
