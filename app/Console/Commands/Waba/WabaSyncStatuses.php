<?php

declare(strict_types=1);

namespace App\Console\Commands\Waba;

use App\Exceptions\Waba\WabaApiException;
use App\Models\Waba\WabaAccount;
use App\Models\Waba\WabaCampaign;
use App\Models\Waba\WabaCampaignRecipient;
use App\Models\Waba\WabaMessage;
use App\Services\Platform\Comms\ContactService;
use App\Services\Platform\Comms\Drivers\WhatsApp\WhatsAppCloudDriver;
use App\Services\Waba\WabaCampaignService;
use App\Services\Waba\WabaInboxService;
use Illuminate\Console\Command;

/**
 * Delivery statuses for wa.jscoretech.com accounts, which have no status webhook: asks GET /messages/{id} for the
 * messages of the last 3 days that are not final yet (sent / delivered), and applies them to the inbox messages and
 * campaign contacts exactly as the Meta webhook does. opted_out also puts the number on the WhatsApp opt-out list.
 * Runs every 2 minutes (routes/console.php).
 */
class WabaSyncStatuses extends Command
{
    protected $signature = 'waba:sync-statuses {--limit=300 : messages checked per run} {--days=3 : how far back}';

    protected $description = 'Fetch delivery statuses from wa.jscoretech.com for recent WhatsApp messages';

    /** wa.jscoretech.com status → the webhook status the services understand (null = not final yet). */
    private const MAP = ['sent' => 'sent', 'delivered' => 'delivered', 'read' => 'read', 'failed' => 'failed', 'opted_out' => 'failed', 'cancelled' => 'failed'];

    /** Poll the delivery status of recent JS Coretech messages (Meta reports by webhook) and refresh the campaigns they touch. */
    public function handle(WhatsAppCloudDriver $api, WabaInboxService $inbox, WabaCampaignService $campaigns, ContactService $contacts): int
    {
        $accounts = WabaAccount::query()->where('provider', 'JSCORETECH')->where('is_active', true)->get()->keyBy('code');
        if ($accounts->isEmpty()) {
            $this->info('No wa.jscoretech.com account.');

            return self::SUCCESS;
        }
        $since = now()->subDays(max(1, (int) $this->option('days')));
        $limit = max(1, (int) $this->option('limit'));

        // message ID => account code: inbox messages and campaign contacts that are not READ / FAILED yet (DEC-291: codes)
        $ids = WabaMessage::query()->where('direction', 'OUT')->whereIn('status', ['SENT', 'DELIVERED'])->whereNotNull('wa_message_id')
            ->whereIn('account_code', $accounts->keys())->where('created_at', '>=', $since)->orderByDesc('id')->limit($limit)
            ->pluck('account_code', 'wa_message_id')->all();
        $campaignAccounts = WabaCampaign::query()->whereIn('account_code', $accounts->keys())->pluck('account_code', 'code');
        WabaCampaignRecipient::query()->whereIn('campaign_code', $campaignAccounts->keys())->whereIn('status', ['SENT', 'DELIVERED'])
            ->whereNotNull('wa_message_id')->where('sent_at', '>=', $since)->orderByDesc('id')->limit($limit)
            ->get(['campaign_code', 'wa_message_id'])
            ->each(function ($r) use (&$ids, $campaignAccounts) {
                $ids[$r->wa_message_id] ??= $campaignAccounts[$r->campaign_code];
            });

        $checked = 0;
        $changed = 0;
        $touched = [];
        foreach (array_slice($ids, 0, $limit, true) as $messageId => $accountCode) {
            $checked++;
            try {
                $data = $api->jscoretech()->status($accounts[$accountCode], (string) $messageId);
            } catch (WabaApiException $e) {
                $this->warn("{$messageId}: ".$e->getMessage());

                continue;
            }
            $raw = strtolower((string) ($data['status'] ?? ''));
            if (! isset(self::MAP[$raw])) {
                continue;   // processing / queued: not final yet
            }
            $reason = (string) ($data['error']['message'] ?? $data['error'] ?? match ($raw) {
                'opted_out' => 'The customer opted out of WhatsApp messages.', 'cancelled' => 'The message was cancelled.', default => 'Delivery failed',
            });
            $status = ['id' => (string) $messageId, 'status' => self::MAP[$raw], 'timestamp' => isset($data['updated_at']) ? (string) strtotime((string) $data['updated_at']) : null,
                'errors' => self::MAP[$raw] === 'failed' ? [['code' => $raw, 'message' => $reason]] : []];
            $status = array_filter($status, fn ($v) => $v !== null);
            if ($campaignCode = $campaigns->applyStatus($status)) {
                $touched[$campaignCode] = true;
            }
            $inbox->applyStatus($status);
            if ($raw === 'opted_out') {
                // the customer's number from our records (in testing mode the API's "to" is the test number)
                $phone = WabaCampaignRecipient::query()->where('wa_message_id', (string) $messageId)->value('phone')
                    ?? WabaMessage::query()->where('wa_message_id', (string) $messageId)->first()?->conversation?->phone;
                if ($phone && ! WhatsAppCloudDriver::testing()) {
                    $contacts->suppress('WHATSAPP', '+'.$phone, 'STOP', 'wa.jscoretech.com: opted out');
                }
            }
            $changed++;
        }
        foreach (array_keys($touched) as $campaignCode) {
            if ($campaign = WabaCampaign::query()->where('code', $campaignCode)->first()) {
                $campaigns->refreshCounts($campaign);
            }
        }
        $this->info("Checked {$checked} message(s), {$changed} with a new status.");

        return self::SUCCESS;
    }
}
