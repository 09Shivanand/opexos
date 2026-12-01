<?php

namespace App\Modules\Audit\Services;

/**
 * Process-wide switch used by bulk operations that record a single summary audit event
 * instead of one event per row. Always use Auditable::withoutAuditing().
 */
final class AuditMute
{
    public static int $depth = 0;
}
