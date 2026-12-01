<?php

use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    App\Modules\Analysis\AnalysisServiceProvider::class,
    App\Modules\Improvement\ImprovementServiceProvider::class,
];
