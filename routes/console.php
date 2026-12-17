<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('winprox:sense-sync-season')->dailyAt('00:05')->timezone('Europe/Brussels');
Schedule::command('winprox:reservations-expire-pending')->everyFiveMinutes();
Schedule::command('winprox:qr-report-email-holds-expire')->everyFiveMinutes();
Schedule::command('winprox:workers-release-expired-lockouts')->everyMinute()->withoutOverlapping(2);
Schedule::command('winprox:recurrence-tick')->dailyAt('06:00');
Schedule::command('winprox:time-auto-close-stale')->everyFiveMinutes()->withoutOverlapping(4);
Schedule::command('winprox:time-remind-clock-in')->everyMinute()->withoutOverlapping(2);
Schedule::command('winprox:time-remind-clock-out')->everyMinute()->withoutOverlapping(2);
Schedule::command('winprox:time-finalize-qr-grace')->dailyAt('04:15');
Schedule::command('winprox:time-expire-clock-display-claims')->hourly();
Schedule::command('winprox:ota-advance')->everyMinute()->withoutOverlapping(5);
Schedule::command('winprox:retention-prune')->dailyAt('03:30');
Schedule::command('winprox:camera-photos-prune')->hourly();
Schedule::command('winprox:tenant-purge-maintenance')->dailyAt('08:00');
Schedule::command('marketing:process-promo-bounces --limit=80')
    ->everyFiveMinutes()
    ->withoutOverlapping(4);
Schedule::command('marketing:process-promo-bounces --all --limit=250')
    ->hourly()
    ->withoutOverlapping(8);
Schedule::command('marketing:release-completed-promo-pauses')
    ->everyFiveMinutes()
    ->withoutOverlapping(4);
Schedule::command('marketing:pause-promo-emails --reason=schedule')
    ->dailyAt('23:00')
    ->timezone('Europe/Brussels');
Schedule::command('translation:backfill-slots')->dailyAt('01:55');
Schedule::command('translation:export')->dailyAt('02:00');
Schedule::command('translation:import')->hourly();
Schedule::command('queue:work database --max-time=55 --sleep=1 --tries=3')
    ->everyMinute()
    ->withoutOverlapping(3);
Schedule::command('queue:work database-long --queue=translations --max-time=55 --sleep=1 --tries=1')
    ->everyMinute()
    ->withoutOverlapping(130);
