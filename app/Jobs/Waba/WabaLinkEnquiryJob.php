<?php

declare(strict_types=1);

namespace App\Jobs\Waba;

use App\Models\Waba\WabaConversation;
use App\Models\Waba\WabaMessage;
use App\Services\Waba\WabaEnquiryLinkService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * Opens or links the enquiry for a newly received WhatsApp message (queued by the webhook, so Meta gets its 200 at once).
 * Idempotent: running it twice for the same message (retries, concurrent messages) links the same enquiry.
 */
class WabaLinkEnquiryJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    /** @var list<int> */
    public array $backoff = [10, 60];

    /** Keep the conversationCode, messageId for the run. */
    public function __construct(public readonly string $conversationCode, public readonly ?int $messageId = null) {}

    /** Link (or open) the enquiry of the conversation for this incoming message (duplicate-aware, DEC-291). */
    public function handle(WabaEnquiryLinkService $links): void
    {
        $conversation = WabaConversation::query()->where('code', $this->conversationCode)->first();
        if ($conversation) {
            $links->linkFromInbound($conversation, $this->messageId ? WabaMessage::query()->find($this->messageId) : null);
        }
    }

    /** A link that keeps failing stays for review in the inbox (UNMATCHED / ERROR); the failure is logged by code only. */
    public function failed(\Throwable $e): void
    {
        Log::warning('WABA enquiry link failed', ['conversation' => $this->conversationCode, 'error' => $e->getMessage()]);
    }
}
