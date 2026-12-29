<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('lieu:expire-claims')->daily();
Schedule::command('crm:sync-entitlements')->everyMinute()->withoutOverlapping();
// Picks up short/duty leave and concessions approved after the day was marked.
Schedule::command('attendance:apply-late-policy')->hourly()->withoutOverlapping();
