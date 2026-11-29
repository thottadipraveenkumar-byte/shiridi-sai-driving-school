<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Hostinger Shared-Hosting Compatible Scheduler
|--------------------------------------------------------------------------
| Single-cron entry point (`php artisan schedule:run` every minute).
| Uses database-backed cache mutex (`withoutOverlapping`) and bounded
| `--stop-when-empty --max-time=45` so no continuous daemon is required.
*/

Schedule::command('queue:work database --stop-when-empty --max-time=45 --sleep=1 --tries=1 --timeout=30')
    ->everyMinute()
    ->withoutOverlapping(2)
    ->onFailure(function (): void {
        Log::error('Scheduled database queue processing failed.');
    });

Schedule::command('queue:prune-failed --hours=336')
    ->dailyAt('02:30')
    ->timezone('Asia/Kolkata')
    ->withoutOverlapping(10)
    ->onFailure(function (): void {
        Log::error('Scheduled failed-job pruning failed.');
    });

Schedule::command('app:backup-run')
    ->dailyAt('03:00')
    ->timezone('Asia/Kolkata')
    ->withoutOverlapping(30)
    ->onFailure(function (): void {
        Log::error('Scheduled application backup failed.');
    });
