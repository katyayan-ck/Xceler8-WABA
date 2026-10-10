<?php

namespace App\Jobs\Platform;

use App\Services\Platform\MonitorService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Hourly health check (DEC-114, to-do 3.6 O5): failed jobs, queue backlog, free disk and log errors are compared with
 * the `monitor.*` settings, and each problem is sent once a day to the holders of `monitor.alert_permission`.
 * Does nothing while `monitor.alerts_enabled` is off.
 */
class MonitorHealthJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 120;

    public int $tries = 1;

    /** Run the checks and send the alerts. */
    public function handle(MonitorService $monitor): void
    {
        $sent = $monitor->alert();
        if ($sent > 0) {
            Log::warning('[Monitor] health alerts sent', ['alerts' => $sent]);
        }
    }

    /** Called by the queue when the job finally fails, so the failure is recorded. */
    public function failed(Throwable $e): void
    {
        Log::error('[Monitor] health check failed: '.$e->getMessage());
    }
}
