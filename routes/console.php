<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('printkaro:cleanup-documents')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('printkaro:cleanup-audit-logs')->hourly();
Schedule::command('printkaro:recover-stale-jobs')->everyFiveMinutes();
Schedule::command('printkaro:sync-agent-release')->hourly();
Schedule::command('licenses:security-maintenance')->everyTenMinutes();
