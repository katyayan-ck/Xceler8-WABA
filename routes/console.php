<?php

use App\Jobs\Fleet\PullGpsPositionsJob;
use App\Jobs\Fleet\PurgeGpsPositionsJob;
use App\Jobs\IAM\PurgeWebSessionsJob;
use App\Jobs\Platform\AutoCloseResolvedTicketsJob;
use App\Jobs\Platform\FlagMissingCallRecordingsJob;
use App\Jobs\Platform\FlagTicketSlaBreachesJob;
use App\Jobs\Platform\MonitorHealthJob;
use App\Jobs\Platform\PurgeDeletedDocumentsJob;
use App\Jobs\Platform\PurgeHelpUsageJob;
use App\Jobs\Platform\PurgeSupportBundlesJob;
use App\Jobs\Platform\QueueHeartbeatJob;
use App\Jobs\Platform\SendDailyDigestsJob;
use App\Jobs\Vehicle\Pricing\PurgePricingChangeLogJob;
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
Schedule::job(new PurgeSupportBundlesJob)->dailyAt('02:45')->name('support-bundles-purge')->withoutOverlapping();   // DEC-094 W16e
Schedule::job(new PurgeHelpUsageJob)->dailyAt('02:50')->name('help-usage-purge')->withoutOverlapping();   // DEC-094 W16f
Schedule::job(new PurgeWebSessionsJob)->dailyAt('02:55')->name('web-sessions-purge')->withoutOverlapping();   // S9, DEC-107
// DEC-161: housekeeping — old pricing change logs, failed jobs after 30 days, finished job batches after 7 days
if (class_exists(PurgePricingChangeLogJob::class)) {   // not in the WABA edition (DEC-355)
    Schedule::job(new PurgePricingChangeLogJob)->dailyAt('03:10')->name('pricing-change-log-purge')->withoutOverlapping();
}
Schedule::command('queue:prune-failed --hours=720')->dailyAt('03:15')->name('failed-jobs-prune');
Schedule::command('queue:prune-batches --hours=168')->dailyAt('03:20')->name('job-batches-prune');
Schedule::job(new FlagTicketSlaBreachesJob)->hourly()->name('ticket-sla-breaches')->withoutOverlapping();
Schedule::job(new AutoCloseResolvedTicketsJob)->dailyAt('03:00')->name('ticket-autoclose')->withoutOverlapping();
Schedule::job(new FlagMissingCallRecordingsJob)->everyFifteenMinutes()->name('call-recordings-sweep')->withoutOverlapping();
// DEC-140 / 141: GPS pull (pull-only drivers) and position retention — only while the fleet module is on (DEC-345)
if (class_exists(PullGpsPositionsJob::class)) {   // not in the WABA edition (DEC-355)
    Schedule::job(new PullGpsPositionsJob)->everyMinute()->name('gps-pull')->withoutOverlapping()->when(fn (): bool => (bool) config('fleet.enabled'));
    Schedule::job(new PurgeGpsPositionsJob)->dailyAt('03:10')->name('gps-positions-purge')->withoutOverlapping()->when(fn (): bool => (bool) config('fleet.enabled'));
}

// DEC-112: heartbeats read by `php artisan app:preflight` — the scheduler beats every minute; a queued job proves a worker
Schedule::call(fn () => PreflightService::beat(PreflightService::SCHEDULER_HEARTBEAT))->everyMinute()->name('scheduler-heartbeat');
Schedule::job(new MonitorHealthJob)->hourly()->name('monitor-health')->withoutOverlapping();   // DEC-114
Schedule::job(new SendDailyDigestsJob)->dailyAt('08:30')->name('daily-digests')->withoutOverlapping();   // DEC-214: follow-ups, tasks, documents, pending bookings
Schedule::job(new QueueHeartbeatJob)->everyFiveMinutes()->name('queue-heartbeat')->withoutOverlapping();

// DEC-191 (owner 19-10): tiered database backups — each run also prunes (6h → weekly → fortnightly → monthly)
Schedule::command('backup:run 6h')->everySixHours()->name('backup-6h')->withoutOverlapping(120);
Schedule::command('backup:run weekly')->weeklyOn(0, '00:30')->name('backup-weekly')->withoutOverlapping(120);
Schedule::command('backup:run fortnightly')->cron('45 0 1,15 * *')->name('backup-fortnightly')->withoutOverlapping(120);
Schedule::command('backup:run monthly')->monthlyOn(1, '01:00')->name('backup-monthly')->withoutOverlapping(120);

// DEC-291 (WABA): start scheduled WhatsApp campaigns when due (sending itself runs on the queue worker)
Schedule::command('waba:start-scheduled')->everyMinute()->name('waba-start-scheduled')->withoutOverlapping();
// wa.jscoretech.com accounts have no status webhook: fetch the delivery statuses of recent messages
Schedule::command('waba:sync-statuses')->everyTwoMinutes()->name('waba-sync-statuses')->withoutOverlapping();
