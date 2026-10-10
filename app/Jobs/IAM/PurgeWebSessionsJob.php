<?php

namespace App\Jobs\IAM;

use App\Services\IAM\WebSessionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Deletes session-register rows not used for `WebSessionService::RETENTION_DAYS` days (to-do S9, DEC-107). Scheduled
 * daily in routes/console.php.
 */
class PurgeWebSessionsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 300;

    public int $tries = 1;

    /** Run the job: purge the old rows and log how many went. */
    public function handle(WebSessionService $sessions): void
    {
        Log::info('[Sessions] purged old web sessions', ['count' => $sessions->purge()]);
    }

    /** Called by the queue when the job finally fails (tries / timeout used up), so the failure is recorded. */
    public function failed(Throwable $e): void
    {
        Log::error('[Sessions] web-session purge failed: '.$e->getMessage());
    }
}
