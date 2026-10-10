<?php

namespace App\Jobs\Platform;

use App\Services\Platform\PreflightService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Proves a queue worker is running (DEC-112): queued every five minutes by the scheduler, it stamps storage/app/preflight/queue.stamp when a
 * worker picks it up. `app:preflight` fails when the stamp is older than 15 minutes.
 */
class QueueHeartbeatJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 30;

    public int $tries = 1;

    /** Stamp the queue heartbeat (now). */
    public function handle(): void
    {
        PreflightService::beat(PreflightService::QUEUE_HEARTBEAT);
    }

    /** Called by the queue when the job finally fails, so the failure is recorded. */
    public function failed(Throwable $e): void
    {
        Log::warning('[Preflight] queue heartbeat failed: '.$e->getMessage());
    }
}
