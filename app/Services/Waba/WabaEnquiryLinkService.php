<?php

declare(strict_types=1);

namespace App\Services\Waba;

use App\Models\CRM\Enquiry;
use App\Models\User;
use App\Models\Waba\WabaCampaign;
use App\Models\Waba\WabaCampaignRecipient;
use App\Models\Waba\WabaConversation;
use App\Models\Waba\WabaMessage;
use App\Services\EnquiryReferenceService;
use App\Services\Sales\Enquiry\WhatsappEnquiryService;
use App\Support\Facades\DataScope;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * Finds (or opens) the enquiry behind an incoming WhatsApp message and links the conversation to it — DEC-291, ported
 * from the WABA team's module and made duplicate-aware as the WhatsApp MOM asks (point 4: one enquiry per customer
 * number, WhatsApp is a communication layer on top of the existing enquiries):
 *
 * 1. The campaign answered: the message the customer replied to (Meta's `context.id`), else the latest campaign message
 *    sent to this number from the same account within `waba.attribution_days`. None → the chat stays in the inbox for
 *    review (link_status UNMATCHED) unless the number already has an enquiry, which it is then linked to.
 *    DEC-369: with no open enquiry, only an "Interested" reply (`isInterested()`, Settings `whatsapp.interested_replies`)
 *    opens one; other campaign replies stay UNMATCHED on the Replies tab (switch: `whatsapp.interested_only`).
 * 2. The enquiry, in this order:
 *    - the campaign contact already carries one (contacts from a saved enquiry filter, or linked earlier);
 *    - **the open enquiry of this mobile, whatever its source** (virtual, master, quick / long, live …), newest
 *      first → EXISTING (the reply is attached to it; no duplicate). A lost / dropped / delivered enquiry is never
 *      reused: the returning customer gets a fresh one (DEC-362, meeting 05-12);
 *    - otherwise a fresh WhatsApp enquiry through `WhatsappEnquiryService::createCampaignEnquiry()` → FRESH.
 * The conversation keeps `enquiry_ref` (XENQ-{id}), `link_kind` FRESH / EXISTING and a note; the screens show the
 * enquiry's own source and link to it. Writes go through the owners: the conversation through `WabaInboxService`, the
 * campaign contact through `WabaCampaignService`. One lock per conversation serialises concurrent messages.
 *
 *   app(WabaEnquiryLinkService::class)->linkFromInbound($conversation, $message);
 */
class WabaEnquiryLinkService
{
    /** Inject the enquiry, inbox, campaign and reference services. */
    public function __construct(
        private readonly WhatsappEnquiryService $enquiries,
        private readonly WabaInboxService $inbox,
        private readonly WabaCampaignService $campaigns,
        private readonly EnquiryReferenceService $references,
    ) {}

    /** Link the conversation for this incoming message; returns the conversation as saved. */
    public function linkFromInbound(WabaConversation $conversation, ?WabaMessage $message = null): WabaConversation
    {
        return Cache::lock('waba-enquiry-link-'.$conversation->code, 60)->block(20, function () use ($conversation, $message) {
            $conversation->refresh();

            return DataScope::off(fn () => $this->link($conversation, $message), 'WABA: link an incoming WhatsApp message to its enquiry');
        });
    }

    /** The newest open enquiry of a mobile number, any source (MOM 4, DEC-362), or null — `WhatsappEnquiryService::existingForMobile()`. */
    public function existingEnquiry(string $phone): ?Enquiry
    {
        return $this->enquiries->existingForMobile($phone);
    }

    /**
     * Open enquiries of a mobile in every segment and its active WhatsApp conversation (DEC-356) —
     * `WhatsappEnquiryService::openForMobile()`, same answer.
     *
     *   app(WabaEnquiryLinkService::class)->openForMobile('9876543210')['has_open'];
     *
     * @return array<string, mixed>
     */
    public function openForMobile(string $phone): array
    {
        return $this->enquiries->openForMobile($phone);
    }

    /**
     * DEC-359 (to-do 1.129): the quick enquiry of the WhatsApp Replies screen — a chat not linked to an enquiry (a general
     * reply or direct message) gets one on the spot: a WhatsApp enquiry (`WhatsappEnquiryService::create()`, campaign name
     * "WhatsApp direct message"), the consultant assigned when given, and the chat linked to it (FRESH). When the number
     * has an enquiry by now, the chat is linked to that one instead (EXISTING, MOM 4) and nothing new is opened.
     *
     *   $enquiry = app(WabaEnquiryLinkService::class)->openEnquiry($conversation, ['name' => 'Ravi', 'segment_code' => 'PV',
     *       'consultant' => 'BMPL-0557', 'remarks' => 'Asked for the Thar price'], backpack_user());
     *
     * @param  array{name?: ?string, segment_code?: ?string, consultant?: ?string, remarks?: ?string}  $data
     *
     * @throws ValidationException already linked, a bad mobile / field, or an unknown consultant
     */
    public function openEnquiry(WabaConversation $conversation, array $data, User $actor): Enquiry
    {
        return Cache::lock('waba-enquiry-link-'.$conversation->code, 60)->block(20, function () use ($conversation, $data, $actor) {
            $conversation->refresh();
            $linked = filled($conversation->enquiry_ref) ? $this->enquiry((string) $conversation->enquiry_ref) : null;
            if ($linked !== null && $this->enquiries->isOpen($linked)) {   // DEC-362: a closed link may get a fresh enquiry
                throw ValidationException::withMessages(['name' => 'This chat is already linked to '.$conversation->enquiry_ref.'.']);
            }

            return DataScope::off(function () use ($conversation, $data, $actor): Enquiry {
                if ($existing = $this->existingEnquiry($conversation->phone)) {
                    $this->inbox->setLink($conversation, ['enquiry_ref' => $this->references->toReference((int) $existing->id), 'link_status' => 'LINKED',
                        'link_kind' => 'EXISTING', 'link_note' => 'The number already had this enquiry: the WhatsApp chat is attached to it.']);

                    return $existing;
                }
                $now = Carbon::now()->format('Y-m-d H:i:s');
                $enquiry = $this->enquiries->create(array_filter([
                    'mobile' => WhatsappEnquiryService::normaliseMobile($conversation->phone),
                    'name' => trim((string) ($data['name'] ?? '')) ?: $conversation->name,
                    'segment_code' => $data['segment_code'] ?? null,
                    'remarks' => $data['remarks'] ?? null,
                    'lead_datetime' => $now,
                    'wapp_campaign_name' => 'WhatsApp direct message',
                    'wapp_campaign_date' => $now,
                ], fn ($v) => $v !== null && $v !== ''), $actor);
                if (filled($data['consultant'] ?? null)) {
                    $enquiry = $this->enquiries->assign($enquiry, WhatsappEnquiryService::ROLE_FSC, (string) $data['consultant'], $actor);
                }
                $this->inbox->setLink($conversation, ['enquiry_ref' => $this->references->toReference((int) $enquiry->id), 'link_status' => 'LINKED',
                    'link_kind' => 'FRESH', 'link_note' => 'Enquiry opened from the WhatsApp Replies screen by '.$actor->name.'.']);

                return $enquiry;
            }, 'WABA: quick enquiry from a WhatsApp reply (duplicate check sees every enquiry)');
        });
    }

    /** Link (or re-check) one conversation. */
    private function link(WabaConversation $conversation, ?WabaMessage $message): WabaConversation
    {
        [$campaign, $how] = $this->campaignFor($conversation, $message);
        $recipient = $campaign
            ? WabaCampaignRecipient::query()->where('campaign_code', $campaign->code)->where('phone', $conversation->phone)->first()
            : null;
        $linked = $conversation->enquiry_ref ? $this->enquiry($conversation->enquiry_ref) : null;
        if ($linked !== null && (! $campaign || $conversation->campaign_code === $campaign->code) && $this->enquiries->isOpen($linked)) {
            return $conversation;   // already linked (for this campaign) to an open enquiry
        }
        // DEC-362: a linked enquiry that has closed since (lost / dropped / delivered) is left as it is — re-link
        $closed = $linked !== null && ! $this->enquiries->isOpen($linked) ? (string) $conversation->enquiry_ref : null;

        $stored = $recipient?->enquiry_ref ? $this->enquiry($recipient->enquiry_ref) : null;
        $enquiry = ($stored !== null && $this->enquiries->isOpen($stored) ? $stored : null) ?? $this->existingEnquiry($conversation->phone);
        $kind = $enquiry ? 'EXISTING' : null;
        $note = $enquiry ? 'The number already had this enquiry: the WhatsApp chat is attached to it.' : null;
        if ($closed !== null) {
            $note = trim(($note ?? '').' The customer came back after '.$closed.' closed.');
        }

        if (! $enquiry && ! $campaign) {
            return $this->inbox->setLink($conversation, ['link_status' => 'UNMATCHED', 'link_kind' => null,
                'link_note' => 'No enquiry for this number and no campaign message to it in the last '.(int) config('waba.attribution_days', 30).' days: review and open an enquiry by hand.']);
        }

        if (! $enquiry && ! $this->isInterested($message)) {
            // DEC-369: only an "Interested" reply opens a campaign enquiry; others wait on the Replies tab (1.129)
            // a link to a closed enquiry is dropped, so the chat shows on the Replies tab (DEC-362)
            return $this->inbox->setLink($conversation, ($closed !== null ? ['enquiry_ref' => null] : []) + ['campaign_code' => $campaign->code, 'link_status' => 'UNMATCHED', 'link_kind' => null,
                'link_note' => mb_substr('Campaign reply that is not "Interested"'.($closed !== null ? ' (earlier enquiry '.$closed.' is closed)' : '').': review it on the Replies tab and open an enquiry by hand if needed.', 0, 255)]);
        }

        if (! $enquiry) {
            try {
                // reuseExisting false: the check above already found none (and runs under this conversation's lock)
                $enquiry = $this->enquiries->createCampaignEnquiry($campaign->code, WhatsappEnquiryService::normaliseMobile($conversation->phone),
                    $this->customerName($conversation, $recipient), array_filter([
                        'campaign_name' => mb_substr($campaign->name, 0, 150),
                        'campaign_date' => ($campaign->started_at ?? $campaign->created_at ?? Carbon::now())->format('Y-m-d H:i:s'),
                        'remarks' => $recipient ? null : 'Opened from a WhatsApp reply by a number that was not a contact of the campaign.',
                    ]), $campaign->created_by ? User::query()->find($campaign->created_by) : null, false);
                $kind = 'FRESH';
                $note = 'Enquiry opened from the WhatsApp reply ('.$how.').'.($closed !== null ? ' The earlier enquiry '.$closed.' is closed.' : '');
            } catch (ValidationException $e) {
                return $this->inbox->setLink($conversation, ['campaign_code' => $campaign->code, 'link_status' => 'ERROR', 'link_kind' => null,
                    'link_note' => mb_substr('The enquiry could not be opened: '.collect($e->errors())->flatten()->implode(' '), 0, 255)]);
            }
        }

        $ref = $this->references->toReference((int) $enquiry->id);
        if ($recipient && ! $recipient->enquiry_ref) {
            $this->campaigns->linkRecipientEnquiry($recipient, $ref);
        }

        return $this->inbox->setLink($conversation, ['enquiry_ref' => $ref, 'campaign_code' => $campaign !== null ? $campaign->code : $conversation->campaign_code,
            'link_status' => 'LINKED', 'link_kind' => $kind, 'link_note' => $note]);
    }

    /**
     * DEC-369: whether an incoming message is an "Interested" reply — its text (the tapped button's, or typed) equals one
     * of Settings `whatsapp.interested_replies` (case and spaces ignored). Always true when `whatsapp.interested_only`
     * is off, or when there is no message (a re-check).
     *
     *   app(WabaEnquiryLinkService::class)->isInterested($message);   // true for the "Interested" button
     */
    public function isInterested(?WabaMessage $message): bool
    {
        if ($message === null || ! (bool) setting('whatsapp.interested_only', true)) {
            return true;
        }
        $norm = fn (mixed $text): string => mb_strtolower((string) preg_replace('/\s+/u', ' ', trim((string) $text)));
        $replies = array_map($norm, array_filter((array) setting('whatsapp.interested_replies', ['Interested']), 'is_scalar'));

        return $norm($message->body) !== '' && in_array($norm($message->body), $replies, true);
    }

    /**
     * The campaign the customer answers, and how it was found.
     *
     * @return array{0: ?WabaCampaign, 1: string}
     */
    private function campaignFor(WabaConversation $conversation, ?WabaMessage $message): array
    {
        $contextId = (string) ($message?->payload['context']['id'] ?? '');
        if ($contextId !== '') {
            $replied = WabaCampaignRecipient::query()->where('wa_message_id', $contextId)->value('campaign_code')
                ?? WabaMessage::query()->where('wa_message_id', $contextId)->where('direction', 'OUT')->value('campaign_code');
            $campaign = $replied ? WabaCampaign::query()->where('account_code', $conversation->account_code)->where('code', $replied)->first() : null;
            if ($campaign) {
                return [$campaign, 'reply to the campaign message'];
            }
        }
        $latest = WabaCampaignRecipient::query()
            ->where('phone', $conversation->phone)->whereNotNull('wa_message_id')
            ->where('sent_at', '>=', now()->subDays((int) config('waba.attribution_days', 30)))
            ->whereIn('campaign_code', WabaCampaign::query()->where('account_code', $conversation->account_code)->select('code'))
            ->orderByDesc('sent_at')->orderByDesc('id')->first();

        return $latest
            ? [WabaCampaign::query()->where('code', $latest->campaign_code)->first(), 'latest campaign sent to this number']
            : [null, ''];
    }

    /** The enquiry of a reference (any state), or null. */
    private function enquiry(string $reference): ?Enquiry
    {
        $id = $this->references->fromReference($reference);

        return $id ? Enquiry::withoutGlobalScopes()->whereNull('deleted_at')->find($id) : null;
    }

    /** The customer's name for a fresh enquiry: the contact's, else the WhatsApp profile name, else the number. */
    private function customerName(WabaConversation $conversation, ?WabaCampaignRecipient $recipient): string
    {
        $name = trim((string) ($recipient?->name ?: $conversation->name));

        return mb_substr($name !== '' ? $name : 'WhatsApp +'.$conversation->phone, 0, 100);
    }
}
