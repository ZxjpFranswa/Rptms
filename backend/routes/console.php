<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('billing:generate-annual-bills')
    ->dailyAt('00:15')
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();

Schedule::command('workflow:send-sla-reminders')
    ->dailyAt('08:00')
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();

Schedule::command('storage:purge-stale-drafts --days=60')
    ->weeklyOn(0, '02:30')
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();
