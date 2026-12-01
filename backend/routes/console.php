<?php

use Illuminate\Support\Facades\Schedule;

// Remove expired Sanctum tokens daily.
Schedule::command('sanctum:prune-expired --hours=24')->daily();

// Data protection (docs/security/data-protection.md).
Schedule::command('opexos:apply-retention')->dailyAt('02:15')->withoutOverlapping()->onOneServer();
Schedule::command('opexos:purge-deleted-workspaces')->dailyAt('03:10')->withoutOverlapping()->onOneServer();
