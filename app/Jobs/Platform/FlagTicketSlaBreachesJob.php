<?php

namespace App\Jobs\Platform;

use App\Services\Platform\Ticket\TicketService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Hourly (FRS TCK-03): flags open tickets past their SLA once and alerts owner, assignees and desk.
 */
class FlagTicketSlaBreachesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 300;

    public int $tries = 1;

    /** Run the job: flag open tickets past their SLA once and alert owner, assignees and desk (FRS TCK-03). */
    public function handle(TicketService $tickets): void
    {
        $flagged = $tickets->flagBreaches();
        if ($flagged > 0) {
            Log::info('[Tickets] SLA breaches flagged', ['count' => $flagged]);
        }
    }

    /** Called by the queue when the job finally fails (tries / timeout used up), so the failure is recorded. */
    public function failed(Throwable $e): void
    {
        Log::error('[Tickets] SLA breach job failed: '.$e->getMessage());
    }
}
