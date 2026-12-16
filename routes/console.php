<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('lieu:expire-claims')->daily();
Schedule::command('crm:sync-entitlements')->everyThirtySeconds()->withoutOverlapping();

\Illuminate\Support\Facades\Schedule::command('crm:sync-entitlements')
    ->everyMinute()
    ->withoutOverlapping();
