<?php

namespace App\Modules\Analysis\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** Fired after a study's analysis cache is rebuilt; KPIs and patterns listen to it. */
final class StudyAnalysisUpdated
{
    use Dispatchable;

    public function __construct(public readonly string $studyId, public readonly string $tenantId) {}
}
