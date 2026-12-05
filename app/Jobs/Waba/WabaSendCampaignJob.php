<?php

declare(strict_types=1);

namespace App\Jobs\Waba;

use App\Models\Waba\WabaCampaign;
use App\Services\Waba\WabaCampaignService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Sends one batch of a RUNNING campaign (config waba.send_batch_size), then queues itself again until every contact is
 * handled, so one job never runs long. On Meta's rate limit it waits (waba.rate_limit_backoff) and continues.
 * One batch per campaign at a time (a lock per campaign); rows are also claimed with a token, so a retried, restarted
 * or duplicated job never sends a contact twice.
 */
class WabaSendCampaignJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 600;

    /** Keep the campaignCode for the run. */
    public function __construct(public readonly string $campaignCode) {}

    /** @return list<object> */
    public function middleware(): array
    {
        // a second copy of the job for the same campaign is dropped: the running one queues the next batch itself
        return [(new WithoutOverlapping('waba-campaign-'.$this->campaignCode))->dontRelease()->expireAfter($this->timeout + 60)];
    }

    /** Send the next batch; queue the following one, again after the provider's rate-limit pause, or when the per-minute limit allows. */
    public function handle(WabaCampaignService $campaigns): void
    {
        $outcome = $campaigns->sendNextBatch($this->campaignCode);
        if ($outcome === 'more') {
            self::dispatch($this->campaignCode);
        } elseif ($outcome === 'retry') {
            self::dispatch($this->campaignCode)->delay(now()->addSeconds((int) config('waba.rate_limit_backoff', 60)));
        } elseif ($outcome === 'wait') {
            // MOM 6: this minute's sending limit is used up — continue when the window opens again. A sync queue (tests,
            // local) ignores delays and would loop: there the run stops for this minute, and the campaign stays RUNNING
            // with its pending contacts until it is queued again (`WabaCampaignService::start()`).
            if (config('queue.connections.'.config('queue.default').'.driver') === 'sync') {
                return;
            }
            $accountCode = (string) WabaCampaign::query()->where('code', $this->campaignCode)->value('account_code');
            self::dispatch($this->campaignCode)->delay(now()->addSeconds($campaigns->secondsUntilSendable($accountCode)));
        }
    }

    /** A batch that crashed: the claimed contacts stay SENDING / UNCONFIRMED (never re-sent blindly); logged by code only. */
    public function failed(\Throwable $e): void
    {
        Log::warning('WABA campaign batch failed', ['campaign' => $this->campaignCode, 'error' => $e->getMessage()]);
    }
}
