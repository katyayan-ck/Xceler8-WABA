<?php

namespace App\Jobs\Platform;

use App\Services\System\SystemResetService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * DEC-216 / D-13: the system reset started from System → House-keeping, run by the queue worker (backup, purge and seed
 * take longer than a web request may run). The controller checked both confirmations and the production guard; the
 * service checks the phrase again, takes the pre-reset backup (stops if it fails) and records the outcome.
 */
class SystemResetJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** Under the queue's retry_after (1900 s, BUG-230) so a reset is never started twice. */
    public int $timeout = 1800;

    public int $tries = 1;

    /** The reset on behalf of a superadmin, with the confirmed phrase and the seed choice. */
    public function __construct(public readonly int $actorId, public readonly string $phrase, public readonly bool $seed = true) {}

    /** Run the reset (guarded again: never on the production site). */
    public function handle(SystemResetService $reset): void
    {
        if ($blocked = $reset->screenBlockedReason()) {
            Log::warning('[Reset] refused: '.$blocked, ['actor' => $this->actorId]);

            return;
        }
        $result = $reset->run($this->phrase, $this->seed, fn (string $line) => Log::info('[Reset] '.$line));
        $result->ok
            ? Log::info('[Reset] '.$result->message, ['actor' => $this->actorId])
            : Log::error('[Reset] '.$result->message, ['actor' => $this->actorId]);
    }

    /** Called by the queue when the job finally fails, so the failure is recorded. */
    public function failed(Throwable $e): void
    {
        Log::error('[Reset] job failed: '.$e->getMessage(), ['actor' => $this->actorId]);
    }
}
