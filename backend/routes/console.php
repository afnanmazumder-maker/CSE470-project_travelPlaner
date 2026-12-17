<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// R9: re-check watched flight routes for price drops.
\Illuminate\Support\Facades\Schedule::command('price-alerts:check')->hourly()->withoutOverlapping();

// R8: ECB publishes reference rates around 16:00 CET.
\Illuminate\Support\Facades\Schedule::command('rates:refresh')->dailyAt('15:30')->withoutOverlapping();

// R18: due reminders (check-in, flights, payments, cancellation and visa deadlines) and daily digests.
\Illuminate\Support\Facades\Schedule::command('reminders:send')->everyFifteenMinutes()->withoutOverlapping();
