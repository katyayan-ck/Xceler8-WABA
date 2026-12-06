<?php

declare(strict_types=1);

namespace App\Services\Waba;

use App\Exceptions\Waba\MissingValueException;
use App\Exceptions\Waba\WabaApiException;
use App\Models\User;
use App\Models\Waba\WabaAccount;
use App\Models\Waba\WabaCampaign;
use App\Models\Waba\WabaCampaignRecipient;
use App\Models\Waba\WabaConversation;
use App\Models\Waba\WabaMessage;
use App\Models\Waba\WabaTemplate;
use App\Services\Platform\Comms\ContactService;
use App\Services\Platform\Comms\Drivers\WhatsApp\WhatsAppCloudDriver;
use App\Services\Platform\Comms\OutboxService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * WhatsApp inbox: stores inbound messages from the webhook, logs outbound ones (inbox replies, inbox templates,
 * campaign sends), applies delivery statuses, and sends replies — free text inside the 24-hour window, an approved
 * template at any time. DEC-291 (ported from the WABA team's module): the only writer of `xlr8_waba_conversations` and
 * `xlr8_waba_messages` (DEC-177 sole writer); references by code (account, conversation WV…, campaign), the replying
 * user by username; an inbound message marks the customer's campaign contact as replied (MOM 4 reply counts).
 * DEC-292: the store behind the `WhatsApp` facade — STOP / UNSUBSCRIBE opts the number out (ContactService) and
 * delivery statuses also update the facade's outbox row.
 */
class WabaInboxService
{
    /** Inject `WhatsAppCloudDriver`, `WabaTemplateService`, `WabaCampaignService`, `ContactService` and `OutboxService`. */
    public function __construct(
        private readonly WhatsAppCloudDriver $api,
        private readonly WabaTemplateService $templates,
        private readonly WabaCampaignService $campaigns,
        private readonly ContactService $contacts,
        private readonly OutboxService $outbox,
    ) {}

    /** Replies that opt the number out of WhatsApp (DEC-292: moved from the old platform WhatsApp service, WA-08). */
    public const STOP_WORDS = ['STOP', 'UNSUBSCRIBE', 'STOP PROMOTIONS', 'OPT OUT', 'OPTOUT'];

    /**
     * Store one inbound message from the webhook: idempotent on the WhatsApp message ID within the receiving account
     * (a unique key, so concurrent webhook retries store it once). Null when it was already stored.
     *
     * @param  array<string, mixed>  $message  Meta's messages[] entry
     */
    public function recordInbound(WabaAccount $account, array $message, ?string $profileName = null): ?WabaMessage
    {
        $waId = (string) ($message['id'] ?? '');
        $from = (string) preg_replace('/\D/', '', (string) ($message['from'] ?? ''));
        if ($waId === '' || $from === '' || WabaMessage::query()->where('account_code', $account->code)->where('wa_message_id', $waId)->where('direction', 'IN')->exists()) {
            return null;
        }
        $at = isset($message['timestamp']) ? Carbon::createFromTimestamp((int) $message['timestamp'], config('app.timezone')) : now();
        $parsed = $this->parseInbound($message);

        try {
            return DB::transaction(fn () => $this->storeInbound($account, $from, $profileName, $waId, $at, $parsed, $message));
        } catch (UniqueConstraintViolationException) {
            return null;   // a concurrent delivery of the same webhook stored it first
        }
    }

    /**
     * @param  array<string, mixed>  $parsed
     * @param  array<string, mixed>  $message
     */
    private function storeInbound(WabaAccount $account, string $from, ?string $profileName, string $waId, Carbon $at, array $parsed, array $message): WabaMessage
    {
        $conversation = $this->conversation($account, $from, $profileName);
        $msg = new WabaMessage([
            'conversation_code' => $conversation->code, 'account_code' => $account->code, 'direction' => 'IN', 'type' => $parsed['type'], 'body' => $parsed['body'],
            'media_id' => $parsed['media_id'], 'media_mime' => $parsed['media_mime'], 'media_name' => $parsed['media_name'],
            'wa_message_id' => $waId, 'status' => 'RECEIVED',
            'payload' => array_filter(['context' => $message['context'] ?? null, 'location' => $message['location'] ?? null, 'referral' => $message['referral'] ?? null]) ?: null,
        ]);
        $msg->created_at = $at;
        $msg->save();
        $conversation->fill([
            'last_message_preview' => $msg->preview(), 'last_direction' => 'IN', 'last_message_at' => $at,
            'last_inbound_at' => $at, 'unread_count' => $conversation->unread_count + 1,
        ])->save();
        $this->campaigns->markReplied($account->code, $from, $at);   // MOM 4: the campaign's reply count
        if (in_array(strtoupper(trim((string) ($parsed['body'] ?? $message['button']['text'] ?? ''))), self::STOP_WORDS, true)) {
            // DEC-292 (WA-08): STOP flips the person's consent and suppresses the number for every WhatsApp send
            if ($personCode = $this->contacts->personByAddress('+'.$from, 'WHATSAPP')) {
                $this->contacts->setConsent($personCode, 'WHATSAPP', false, 'INBOUND_STOP');
            }
            $this->contacts->suppress('WHATSAPP', '+'.$from, 'STOP');
        }

        return $msg;
    }

    /**
     * Log an outbound message in the customer's conversation.
     *
     * @param  array<string, mixed>  $extra  type, template_name, campaign_code, sent_by (username), media_*, payload
     */
    public function recordOutbound(WabaAccount $account, string $phone, string $body, string $waMessageId, array $extra = []): WabaMessage
    {
        if (WhatsAppCloudDriver::testing()) {
            // testing mode: the message really went to the test number; the thread shows where
            $extra['payload'] = ['testing_to' => WhatsAppCloudDriver::testNumber()] + (array) ($extra['payload'] ?? []);
        }

        return DB::transaction(function () use ($account, $phone, $body, $waMessageId, $extra) {
            $conversation = $this->conversation($account, $phone);
            $msg = WabaMessage::create($extra + [
                'conversation_code' => $conversation->code, 'account_code' => $account->code, 'direction' => 'OUT', 'type' => 'text', 'body' => $body,
                'wa_message_id' => $waMessageId, 'status' => 'SENT',
            ]);
            $conversation->fill(['last_message_preview' => $msg->preview(), 'last_direction' => 'OUT', 'last_message_at' => now()])->save();

            return $msg;
        });
    }

    /** Log a campaign message that was just sent (shows in the inbox thread; the customer's reply lands under it). */
    public function recordCampaignSend(WabaCampaign $campaign, WabaCampaignRecipient $recipient, array $components, string $waMessageId): void
    {
        $template = $campaign->template;
        $this->recordOutbound($campaign->account, $recipient->phone, $this->templates->renderText($template, $components), $waMessageId, [
            'type' => 'template', 'template_name' => $template->name, 'campaign_code' => $campaign->code,
        ]);
    }

    /**
     * A delivery status from the webhook for an inbox-logged message. Returns true when a message was found.
     *
     * @param  array<string, mixed>  $status
     */
    public function applyStatus(array $status): bool
    {
        $msg = WabaMessage::query()->where('wa_message_id', (string) ($status['id'] ?? ''))->where('direction', 'OUT')->first();
        $new = strtoupper((string) ($status['status'] ?? ''));
        if (! $msg || ! isset(WabaMessage::RANK[$new])) {
            return $msg !== null;
        }
        if ($new === 'FAILED') {
            $error = (array) ($status['errors'][0] ?? []);
            $msg->update(['status' => 'FAILED', 'error_message' => mb_substr((string) ($error['error_data']['details'] ?? $error['message'] ?? $error['title'] ?? 'Delivery failed'), 0, 500)]);
        } elseif ($msg->status !== 'FAILED' && WabaMessage::RANK[$new] > (WabaMessage::RANK[$msg->status] ?? 0)) {
            $msg->update(['status' => $new]);
        }
        // DEC-292: a message sent through the WhatsApp facade also has an outbox row (no-op otherwise)
        $this->outbox->markByProviderId('WHATSAPP', (string) $msg->wa_message_id, (string) $msg->status, $msg->status === 'FAILED' ? $msg->error_message : null);

        return true;
    }

    /** Reply with free text (inside the 24-hour window). */
    public function sendText(WabaConversation $conversation, string $text, ?int $userId): WabaMessage
    {
        $text = trim($text);
        if ($text === '' || mb_strlen($text) > 4096) {
            throw ValidationException::withMessages(['text' => 'Type a message of up to 4096 characters.']);
        }
        if (! $conversation->windowOpen()) {
            throw ValidationException::withMessages(['text' => 'The 24-hour window is closed: the customer has not written in the last 24 hours. Send an approved template instead.']);
        }
        $account = $this->activeAccount($conversation);
        $waId = $this->api->sendText($account, $conversation->phone, $text);

        return $this->recordOutbound($account, $conversation->phone, $text, $waId, ['sent_by' => $this->username($userId)]);
    }

    /**
     * Send an approved template (any time). $values: placeholder key (body.1, header.1, button.0 …) => text.
     *
     * @param  array<string, string>  $values
     */
    public function sendTemplate(WabaConversation $conversation, string $templateCode, array $values, ?int $userId, ?UploadedFile $headerFile = null): WabaMessage
    {
        $account = $this->activeAccount($conversation);
        $template = WabaTemplate::query()->where('account_code', $account->code)->where('status', 'APPROVED')->where('code', $templateCode)->first();
        if (! $template) {
            throw ValidationException::withMessages(['template_code' => 'Pick an approved template of this WhatsApp account.']);
        }
        // a one-off "campaign" in memory: every variable is fixed text; a media header is uploaded first
        $campaign = new WabaCampaign;
        if ($template->hasMediaHeader()) {
            if (! $headerFile) {
                throw ValidationException::withMessages(['header_file' => 'This template has a '.strtolower($template->header_type).' header: attach the file.']);
            }
            $rules = ['IMAGE' => 'mimes:jpg,jpeg,png|max:5120', 'VIDEO' => 'mimes:mp4,3gp|max:16384', 'DOCUMENT' => 'mimes:pdf|max:102400'];
            Validator::make(['header_file' => $headerFile], ['header_file' => 'file|'.$rules[$template->header_type]], [], ['header_file' => 'header '.strtolower($template->header_type)])->validate();
            $campaign->forceFill([
                'header_media_id' => $this->api->uploadMedia($account, $headerFile->getRealPath(), (string) $headerFile->getMimeType(), $headerFile->getClientOriginalName()),
                'header_media_name' => mb_substr($headerFile->getClientOriginalName(), 0, 255),
            ]);
        }
        $map = [];
        foreach ($this->templates->placeholders($template) as $p) {
            $map[$p['key']] = ['source' => 'static', 'value' => trim((string) ($values[$p['key']] ?? '')), 'fallback' => null];
        }
        $campaign->forceFill(['variable_map' => $map]);
        $campaign->setRelation('template', $template);
        try {
            $components = $this->campaigns->components($campaign, (new WabaCampaignRecipient)->forceFill(['phone' => $conversation->phone, 'name' => $conversation->name]));
        } catch (MissingValueException $e) {
            throw ValidationException::withMessages(['template_values' => 'Fill every template variable.']);
        }
        $waId = $this->api->sendTemplate($account, $conversation->phone, $template->name, $template->language, $components);

        return $this->recordOutbound($account, $conversation->phone, $this->templates->renderText($template, $components), $waId, [
            'type' => 'template', 'template_name' => $template->name, 'sent_by' => $this->username($userId),
        ]);
    }

    /**
     * Send an image or a document inside the 24-hour window (WhatsApp's rule for free-form messages). Types and sizes
     * follow config('waba.attachments'): JPEG / PNG up to 5 MB, PDF / Office / text documents up to 100 MB.
     */
    public function sendMedia(WabaConversation $conversation, UploadedFile $file, ?string $caption, ?int $userId): WabaMessage
    {
        if (! $conversation->windowOpen()) {
            throw ValidationException::withMessages(['file' => 'The 24-hour window is closed: files can only be sent after the customer writes. Send an approved template instead.']);
        }
        $extension = strtolower($file->getClientOriginalExtension() ?: (string) $file->guessExtension());
        $type = collect(config('waba.attachments'))->search(fn (array $rule) => in_array($extension, $rule['mimes'], true));
        if ($type === false) {
            throw ValidationException::withMessages(['file' => 'Send a JPEG / PNG image or a PDF, Word, Excel, PowerPoint or text document.']);
        }
        $rule = config('waba.attachments.'.$type);
        Validator::make(['file' => $file], ['file' => 'required|file|mimes:'.implode(',', $rule['mimes']).'|max:'.$rule['max_kb']], [], ['file' => $type])->validate();
        $caption = $caption !== null && trim($caption) !== '' ? mb_substr(trim($caption), 0, 1024) : null;

        $account = $this->activeAccount($conversation);
        $name = mb_substr($file->getClientOriginalName(), 0, 255);
        $mime = (string) $file->getMimeType();
        $mediaId = $this->api->uploadMedia($account, $file->getRealPath(), $mime, $name);
        $waId = $this->api->sendMedia($account, $conversation->phone, $type, $mediaId, $caption, $name);

        return $this->recordOutbound($account, $conversation->phone, (string) $caption, $waId, [
            'type' => $type, 'media_id' => $mediaId, 'media_mime' => $mime, 'media_name' => $name, 'sent_by' => $this->username($userId),
        ]);
    }

    /** Find or open the conversation of a number on an account (keeps the newest profile name). */
    public function conversation(WabaAccount $account, string $phone, ?string $name = null): WabaConversation
    {
        $conversation = WabaConversation::query()->where('account_code', $account->code)->where('phone', $phone)->first()
            ?? WabaConversation::query()->create(['code' => $this->nextConversationCode(), 'account_code' => $account->code, 'phone' => $phone]);
        if ($name !== null && trim($name) !== '' && $conversation->name !== trim($name)) {
            $conversation->name = mb_substr(trim($name), 0, 150);
            $conversation->save();
        }

        return $conversation;
    }

    /**
     * The approved templates of an account the composers may send, with their variables (a media-header template
     * needs its file attached when sent). Drafts, pending, rejected, paused and disabled templates are never offered.
     *
     * @return list<array{code: string, name: string, language: string, category: string, header_type: string, body: string, variables: list<array{key: string, label: string, example: ?string}>}>
     */
    public function templateOptions(string $accountCode): array
    {
        return WabaTemplate::query()->where('account_code', $accountCode)->where('status', 'APPROVED')->orderBy('name')->get()
            ->map(fn (WabaTemplate $t) => ['code' => $t->code, 'name' => $t->name, 'language' => $t->language, 'category' => $t->category,
                'header_type' => $t->header_type, 'body' => $t->body_text, 'variables' => $this->templates->placeholders($t)])->values()->all();
    }

    /**
     * The enquiry link of a conversation (MOM 4, set by `WabaEnquiryLinkService`): enquiry_ref, campaign_code,
     * link_status (LINKED / UNMATCHED / ERROR), link_kind (FRESH / EXISTING) and link_note. Returns it saved.
     *
     * @param  array{enquiry_ref?: ?string, campaign_code?: ?string, link_status?: ?string, link_kind?: ?string, link_note?: ?string}  $link
     */
    public function setLink(WabaConversation $conversation, array $link): WabaConversation
    {
        $conversation->fill(array_intersect_key($link, array_flip(['enquiry_ref', 'campaign_code', 'link_status', 'link_kind', 'link_note'])))->save();

        return $conversation;
    }

    /** Opened in the inbox: clear the unread count. */
    public function markRead(WabaConversation $conversation): void
    {
        if ($conversation->unread_count > 0) {
            $conversation->update(['unread_count' => 0]);
        }
    }

    /**
     * DEC-333: the inbox tabs — all, reply window open (customer wrote in the last 24 h), template only, unread; DEC-359:
     * replies = chats not linked to an enquiry yet (general replies, direct messages), the WhatsApp Replies menu.
     */
    public const TABS = ['all', 'open', 'closed', 'unread', 'replies'];

    /**
     * DEC-333: limit a conversation query to one inbox tab (unknown tab = all).
     *
     * @param  Builder<WabaConversation>  $query
     * @return Builder<WabaConversation>
     */
    public function applyTab(Builder $query, string $tab): Builder
    {
        $since = now()->subHours(WabaConversation::WINDOW_HOURS);

        return match ($tab) {
            'open' => $query->where('last_inbound_at', '>', $since),
            'closed' => $query->where(fn (Builder $q) => $q->whereNull('last_inbound_at')->orWhere('last_inbound_at', '<=', $since)),
            'unread' => $query->where('unread_count', '>', 0),
            'replies' => $query->where(fn (Builder $q) => $q->whereNull('enquiry_ref')->orWhere('enquiry_ref', '')),
            default => $query,
        };
    }

    /**
     * DEC-333: the count of each inbox tab for an already filtered (team, account, search) conversation query.
     *
     *   $counts = $inbox->tabCounts($scopedQuery);   // ['all' => 12, 'open' => 3, 'closed' => 9, 'unread' => 2, 'replies' => 4]
     *
     * @param  Builder<WabaConversation>  $query
     * @return array{all: int, open: int, closed: int, unread: int, replies: int}
     */
    public function tabCounts(Builder $query): array
    {
        $counts = [];
        foreach (self::TABS as $tab) {
            $counts[$tab] = $this->applyTab(clone $query, $tab)->count();
        }

        /** @var array{all: int, open: int, closed: int, unread: int, replies: int} $counts */
        return $counts;
    }

    /** Conversations with unread messages (menu badge). */
    public function unreadConversations(): int
    {
        return WabaConversation::query()->where('unread_count', '>', 0)->count();
    }

    /**
     * Meta's inbound message as type / text / media.
     *
     * @param  array<string, mixed>  $m
     * @return array{type: string, body: ?string, media_id: ?string, media_mime: ?string, media_name: ?string}
     */
    public function parseInbound(array $m): array
    {
        $type = strtolower((string) ($m['type'] ?? 'unsupported'));
        $out = ['type' => $type, 'body' => null, 'media_id' => null, 'media_mime' => null, 'media_name' => null];
        switch ($type) {
            case 'text':
                $out['body'] = (string) ($m['text']['body'] ?? '');
                break;
            case 'image': case 'video': case 'audio': case 'document': case 'sticker':
                $media = (array) ($m[$type] ?? []);
                $out['media_id'] = isset($media['id']) ? (string) $media['id'] : null;
                $out['media_mime'] = isset($media['mime_type']) ? (string) $media['mime_type'] : null;
                $out['media_name'] = isset($media['filename']) ? mb_substr((string) $media['filename'], 0, 255) : null;
                $out['body'] = isset($media['caption']) ? (string) $media['caption'] : null;
                break;
            case 'button':
                $out['body'] = (string) ($m['button']['text'] ?? '');
                break;
            case 'interactive':
                $reply = (array) ($m['interactive']['button_reply'] ?? $m['interactive']['list_reply'] ?? []);
                $out['body'] = (string) ($reply['title'] ?? '[interactive reply]');
                break;
            case 'location':
                $l = (array) ($m['location'] ?? []);
                $out['body'] = trim(implode(' · ', array_filter([$l['name'] ?? null, $l['address'] ?? null])).' ('.($l['latitude'] ?? '?').', '.($l['longitude'] ?? '?').')');
                break;
            case 'reaction':
                $out['body'] = 'Reacted '.($m['reaction']['emoji'] ?? '');
                break;
            case 'contacts':
                $out['body'] = 'Shared contact: '.implode(', ', array_map(fn ($c) => (string) ($c['name']['formatted_name'] ?? ''), (array) ($m['contacts'] ?? [])));
                break;
            default:
                $out['type'] = 'unsupported';
                $out['body'] = '[A '.$type.' message — open WhatsApp to see it]';
        }

        return $out;
    }

    private function activeAccount(WabaConversation $conversation): WabaAccount
    {
        $account = $conversation->account;
        if (! $account || $account->trashed() || ! $account->is_active) {
            throw new WabaApiException('The WhatsApp account of this conversation is inactive or deleted.');
        }

        return $account;
    }

    /** The username stored as `sent_by` (DEC-291: users by code, not id). */
    private function username(?int $userId): ?string
    {
        return $userId ? User::query()->whereKey($userId)->value('username') : null;
    }

    /** The next conversation code: WV + 8 digits. */
    private function nextConversationCode(): string
    {
        $last = WabaConversation::withTrashed()->where('code', 'like', 'WV%')->orderByDesc('id')->value('code');

        return 'WV'.str_pad((string) ((int) substr((string) $last, 2) + 1), 8, '0', STR_PAD_LEFT);
    }
}
