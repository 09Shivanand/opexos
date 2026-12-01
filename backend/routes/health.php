<?php

use App\Modules\System\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Route;

// The API serves no HTML. The SPA is deployed separately (frontend/).
Route::get('/health', [HealthController::class, 'live'])->name('health.live');
Route::get('/health/ready', [HealthController::class, 'ready'])->name('health.ready');
Route::get('/metrics', \App\Modules\System\Http\Controllers\MetricsController::class)->name('metrics');
