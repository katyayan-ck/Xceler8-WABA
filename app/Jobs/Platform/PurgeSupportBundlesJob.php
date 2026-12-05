<?php

namespace App\Jobs\Platform;

use App\Services\Platform\Help\SupportRequestService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Deletes support-request diagnostic zips older than `support.bundle_retention_days` (DEC-094, W16e; FRS §5.2). The
 * request and its ticket stay. Scheduled daily in routes/console.php.
 */
class PurgeSupportBundlesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 600;

    public int $tries = 1;

    /** Run the job: deletes support-request diagnostic zips older than `support.bundle_retention_days` (DEC-094, W16e). */
    public function handle(SupportRequestService $support): void
    {
        Log::info('[Support] purged diagnostic bundles', ['count' => $support->purge()]);
    }

    /** Called by the queue when the job finally fails (tries / timeout used up), so the failure is recorded. */
    public function failed(Throwable $e): void
    {
        Log::error('[Support] bundle purge failed: '.$e->getMessage());
    }
}
