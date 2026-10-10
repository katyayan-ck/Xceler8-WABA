<?php

use App\Jobs\IAM\PurgeWebSessionsJob;
use App\Jobs\Platform\AutoCloseResolvedTicketsJob;
use App\Jobs\Platform\FlagMissingCallRecordingsJob;
use App\Jobs\Platform\FlagTicketSlaBreachesJob;
use App\Jobs\Platform\MonitorHealthJob;
use App\Jobs\Platform\PurgeDeletedDocumentsJob;
use App\Jobs\Platform\QueueHeartbeatJob;
use App\Services\Platform\PreflightService;
use App\Services\Platform\Settings\SettingsService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Settings cache (FRS §1): warm on deploy, clear after a manual DB change.
Artisan::command('settings:cache', function (SettingsService $settings) {
    $settings->clearCache();
    $this->info('Cached '.$settings->warm().' settings.');
})->purpose('Clear and re-warm the settings cache');

Artisan::command('settings:clear', function (SettingsService $settings) {
    $settings->clearCache();
    $this->info('Settings cache cleared.');
})->purpose('Clear the settings cache');

// Platform utilities schedule (DEC-061+)
Schedule::job(new PurgeDeletedDocumentsJob)->dailyAt('02:30')->name('docs-purge')->withoutOverlapping();
Schedule::job(new PurgeWebSessionsJob)->dailyAt('02:55')->name('web-sessions-purge')->withoutOverlapping();   // S9, DEC-107
Schedule::job(new FlagTicketSlaBreachesJob)->hourly()->name('ticket-sla-breaches')->withoutOverlapping();
Schedule::job(new AutoCloseResolvedTicketsJob)->dailyAt('03:00')->name('ticket-autoclose')->withoutOverlapping();
Schedule::job(new FlagMissingCallRecordingsJob)->everyFifteenMinutes()->name('call-recordings-sweep')->withoutOverlapping();

// DEC-112: heartbeats read by `php artisan app:preflight` — the scheduler beats every minute; a queued job proves a worker
Schedule::call(fn () => PreflightService::beat(PreflightService::SCHEDULER_HEARTBEAT))->everyMinute()->name('scheduler-heartbeat');
Schedule::job(new MonitorHealthJob)->hourly()->name('monitor-health')->withoutOverlapping();   // DEC-114
Schedule::job(new QueueHeartbeatJob)->everyFiveMinutes()->name('queue-heartbeat')->withoutOverlapping();
