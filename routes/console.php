<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('contracts:expire')->dailyAt('00:01')->withoutOverlapping();
Schedule::command('bookings:expire')->hourly()->withoutOverlapping();
Schedule::command('invoices:mark-overdue')->dailyAt('00:05')->withoutOverlapping();
Schedule::command('invoices:generate')->monthlyOn(1, '00:10')->withoutOverlapping();
Schedule::command('invoices:remind --days=3')->dailyAt('08:00')->withoutOverlapping();
Schedule::command('midtrans:check-status --days=30')->hourly()->withoutOverlapping();
Schedule::command('midtrans:check-status --include-paid --days=30')->dailyAt('00:15')->withoutOverlapping();
Schedule::command('system:backup')->dailyAt('02:00')->withoutOverlapping();
Schedule::command('system:heartbeat')->everyMinute()->withoutOverlapping();
Schedule::job(new \App\Jobs\QueueHeartbeatJob)->everyFiveMinutes()->withoutOverlapping();
