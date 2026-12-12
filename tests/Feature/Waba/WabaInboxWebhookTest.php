<?php

declare(strict_types=1);

namespace Tests\Feature\Waba;

use App\Models\CRM\Enquiry;
use App\Models\Waba\WabaCampaignRecipient;
use App\Models\Waba\WabaConversation;
use App\Models\Waba\WabaMessage;
use App\Models\Waba\WabaTemplate;
use App\Services\EnquiryReferenceService;
use App\Services\Sales\Enquiry\WhatsappEnquiryService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * 22-11-2026: the inbox (new conversation to a new number with a template, images and documents within the window),
 * the webhook (verification, signature, de-duplication per account) and opening the enquiry of an incoming message
 * (linked recipient, recipient without enquiry, sender absent from the campaign, no campaign, retries).
 */
class WabaInboxWebhookTest extends TestCase
{
    use DatabaseTransactions, WabaFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->superadmin(), 'backpack');
        $this->fakeMeta();
    }

    public function test_new_conversation_sends_an_approved_template_to_a_number_with_no_lead(): void
    {
        $account = $this->account();
        $template = $this->template($account);
        $this->template($account, ['name' => 'zq_pending', 'status' => 'PENDING']);

        $this->post(route('waba.inbox.start'), ['account_code' => $account->code, 'phone' => '98765 00099', 'name' => 'New Person'])->assertRedirect();
        $conversation = WabaConversation::query()->where('account_code', $account->code)->where('phone', '919876500099')->firstOrFail();
        $page = $this->get(route('waba.inbox.show', $conversation->code))->assertOk()->assertSee($template->name);
        $page->assertDontSee('zq_pending', false);   // only approved templates are offered

        $this->post(route('waba.inbox.template', $conversation->code), ['template_code' => $template->code, 'values' => ['body:1' => 'Ravi']])->assertRedirect();
        $sent = $this->sentMessages();
        $this->assertCount(1, $sent);
        $this->assertSame(['919876500099', 'template', 'Ravi'], [$sent[0]['to'], $sent[0]['type'], $sent[0]['template']['components'][0]['parameters'][0]['text']]);
        $this->assertSame('Hello Ravi, our offer is live.', WabaMessage::query()->where('conversation_code', $conversation->code)->value('body'));

        // a template that is not approved is refused
        $pending = WabaTemplate::query()->where('name', 'zq_pending')->firstOrFail();
        $this->post(route('waba.inbox.template', $conversation->code), ['template_code' => $pending->code])->assertSessionHasErrors('template_code');
        $this->assertCount(1, $this->sentMessages());
    }

    public function test_images_and_documents_go_out_inside_the_window_only(): void
    {
        $account = $this->account();
        $conversation = $this->conversationRow($account, ['phone' => '919876500098']);

        // closed window: refused, nothing sent
        $this->post(route('waba.inbox.attach', $conversation->code), ['file' => UploadedFile::fake()->image('car.jpg')])->assertSessionHasErrors('file');
        $this->assertSame([], $this->sentMessages());

        $conversation->update(['last_inbound_at' => now()->subHour()]);
        $this->post(route('waba.inbox.attach', $conversation->code), ['file' => UploadedFile::fake()->image('car.jpg'), 'caption' => 'Your car'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('waba.inbox.attach', $conversation->code), ['file' => UploadedFile::fake()->create('quote.pdf', 120, 'application/pdf')])->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('waba.inbox.attach', $conversation->code), ['file' => UploadedFile::fake()->create('virus.exe', 10)])->assertSessionHasErrors('file');

        $sent = $this->sentMessages();
        $this->assertSame(['image', 'document'], array_column($sent, 'type'));
        $this->assertSame('Your car', $sent[0]['image']['caption']);
        $this->assertSame('quote.pdf', $sent[1]['document']['filename']);
        $this->assertSame(['image', 'document'], WabaMessage::query()->where('conversation_code', $conversation->code)->orderBy('id')->pluck('type')->all());
    }

    public function test_webhook_verifies_checks_signatures_and_stores_a_message_once_per_account(): void
    {
        config(['waba.webhook_verify_token' => 'zq-verify']);
        $this->get(route('api.waba.webhook.verify', ['hub_mode' => 'subscribe', 'hub_verify_token' => 'zq-verify', 'hub_challenge' => '42']))->assertOk()->assertSee('42');
        $this->get(route('api.waba.webhook.verify', ['hub_mode' => 'subscribe', 'hub_verify_token' => 'wrong', 'hub_challenge' => '42']))->assertForbidden();

        $account = $this->account();
        $other = $this->account(['name' => 'ZQ Other']);
        $msg = $this->inbound('919876500097', 'wamid.ZQIN1', 'Hi');
        $this->webhook($account, [$msg], contacts: [['wa_id' => '919876500097', 'profile' => ['name' => 'Webhook Person']]])->assertOk();
        $this->webhook($account, [$msg])->assertOk();   // Meta retries
        $this->webhook($other, [$msg])->assertOk();      // same ID on another account is that account's message
        $this->assertSame(1, WabaMessage::query()->where('account_code', $account->code)->where('wa_message_id', 'wamid.ZQIN1')->count());
        $this->assertSame(1, WabaMessage::query()->where('account_code', $other->code)->where('wa_message_id', 'wamid.ZQIN1')->count());
        $this->assertSame('Webhook Person', WabaConversation::query()->where('account_code', $account->code)->where('phone', '919876500097')->value('name'));

        // with an app secret a forged call is refused
        $account->update(['app_secret' => 'zq-secret']);
        $this->webhook($account, [$this->inbound('919876500097', 'wamid.ZQFORGED')])->assertStatus(401);
        $this->assertFalse(WabaMessage::query()->where('wa_message_id', 'wamid.ZQFORGED')->exists());
    }

    public function test_an_incoming_reply_opens_or_links_the_enquiry_of_its_campaign_idempotently(): void
    {
        $account = $this->account();
        $template = $this->template($account);
        $refs = app(EnquiryReferenceService::class);
        $linked = app(WhatsappEnquiryService::class)->createCampaignEnquiry('ZQ-PRE', '9876500001', 'Linked Lead');
        $campaign = $this->sentCampaign($account, $template, "9876500001, Linked Lead\n9876500002, Not Yet");
        WabaCampaignRecipient::query()->where('campaign_code', $campaign->code)->where('phone', '919876500001')->update(['enquiry_ref' => $refs->toReference((int) $linked->id)]);
        $wamids = WabaCampaignRecipient::query()->where('campaign_code', $campaign->code)->pluck('wa_message_id', 'phone');
        $before = Enquiry::withoutGlobalScopes()->count();
        $enquiryOf = fn (WabaConversation $c) => Enquiry::withoutGlobalScopes()->findOrFail($refs->fromReference($c->enquiry_ref));

        // 1. the contact already has an enquiry: attach the chat to it (EXISTING)
        $this->webhook($account, [$this->inbound('919876500001', 'wamid.ZQR1', 'Yes', $wamids['919876500001'])])->assertOk();
        $c1 = WabaConversation::query()->where('account_code', $account->code)->where('phone', '919876500001')->firstOrFail();
        $this->assertSame([$refs->toReference((int) $linked->id), $campaign->code, 'LINKED', 'EXISTING'], [$c1->enquiry_ref, $c1->campaign_code, $c1->link_status, $c1->link_kind]);
        $this->assertSame($before, Enquiry::withoutGlobalScopes()->count());

        // 2. a contact without an enquiry: a reply that is not "Interested" waits on the Replies tab (DEC-369) …
        $this->webhook($account, [$this->inbound('919876500002', 'wamid.ZQR2', 'Price?')], contacts: [['wa_id' => '919876500002', 'profile' => ['name' => 'Profile Name']]])->assertOk();
        $waiting = WabaConversation::query()->where('account_code', $account->code)->where('phone', '919876500002')->firstOrFail();
        $this->assertSame([null, 'UNMATCHED', $campaign->code], [$waiting->enquiry_ref, $waiting->link_status, $waiting->campaign_code]);
        $this->assertSame($before, Enquiry::withoutGlobalScopes()->count());
        // … the "Interested" button opens one through createCampaignEnquiry() (FRESH), then reused on retries / new messages
        $this->webhook($account, [$this->inbound('919876500002', 'wamid.ZQR2B', ' interested ')])->assertOk();
        $this->webhook($account, [$this->inbound('919876500002', 'wamid.ZQR2B', ' interested ')])->assertOk();
        $this->webhook($account, [$this->inbound('919876500002', 'wamid.ZQR3', 'Hello?')])->assertOk();
        $c2 = WabaConversation::query()->where('account_code', $account->code)->where('phone', '919876500002')->firstOrFail();
        $opened = $enquiryOf($c2);
        $this->assertSame(['9876500002', $campaign->code, 'Not Yet', 'WHATSAPP'], [$opened->mobile, $opened->wapp_campaign_id, $opened->name, $opened->current_origin]);
        $this->assertSame('FRESH', $c2->link_kind);
        $this->assertSame($before + 1, Enquiry::withoutGlobalScopes()->count(), 'one enquiry for the retry and the second message');
        $this->assertSame($c2->enquiry_ref, WabaCampaignRecipient::query()->where('campaign_code', $campaign->code)->where('phone', '919876500002')->value('enquiry_ref'));
        $this->assertNotNull(WabaCampaignRecipient::query()->where('campaign_code', $campaign->code)->where('phone', '919876500002')->value('replied_at'), 'the reply is counted');

        // 3. a sender absent from the campaign (a forwarded campaign message): the enquiry is opened for the sender
        $this->webhook($account, [$this->inbound('919876500003', 'wamid.ZQR4', 'Interested', $wamids['919876500001'])])->assertOk();
        $c3 = WabaConversation::query()->where('account_code', $account->code)->where('phone', '919876500003')->firstOrFail();
        $this->assertSame(['9876500003', $campaign->code], [$enquiryOf($c3)->mobile, $enquiryOf($c3)->wapp_campaign_id]);
        $this->assertFalse(WabaCampaignRecipient::query()->where('campaign_code', $campaign->code)->where('phone', '919876500003')->exists());

        // 4. no campaign for this number: kept in the inbox, unassigned for review, no enquiry
        $this->webhook($account, [$this->inbound('919876500004', 'wamid.ZQR5', 'Who is this?')])->assertOk();
        $c4 = WabaConversation::query()->where('account_code', $account->code)->where('phone', '919876500004')->firstOrFail();
        $this->assertSame([null, 'UNMATCHED'], [$c4->enquiry_ref, $c4->link_status]);
        $this->assertSame(1, WabaMessage::query()->where('conversation_code', $c4->code)->count());
        $this->assertSame($before + 2, Enquiry::withoutGlobalScopes()->count());

        // the inbox shows the real enquiry link and "unassigned" for review
        $this->get(route('waba.inbox.show', $c2->code))->assertOk()->assertSee(route('sales.enquiry.view', $opened->id), false)->assertSee('Open enquiry');
        $this->get(route('waba.inbox.show', $c4->code))->assertOk()->assertSee('Unassigned');

        // phase 3 (MOM 4): the campaign shows its replies and each contact's enquiry with Fresh / Existing
        $this->get(route('waba.campaigns.show', $campaign->code))->assertOk()->assertSee('Replied')
            ->assertSee($c2->enquiry_ref)->assertSee(route('sales.enquiry.view', $opened->id), false)->assertSee('Fresh')->assertSee('Existing');
        $this->assertGreaterThan(0, $campaign->refresh()->replied_count);
        $this->get(route('waba.campaigns.index'))->assertOk()->assertSee('Replied');
    }

    /** MOM 4: a number that already has an enquiry of any source is never given a duplicate, campaign or not. */
    public function test_a_reply_from_a_number_with_an_enquiry_of_another_source_links_to_it(): void
    {
        $account = $this->account();
        $refs = app(EnquiryReferenceService::class);
        $existing = app(WhatsappEnquiryService::class)->createCampaignEnquiry('ZQ-OTHER', '9876500021', 'Walk-in Lead');
        $campaign = $this->sentCampaign($account, $this->template($account), "9876500021, Walk-in Lead\n9876500022, Nobody");
        $wamids = WabaCampaignRecipient::query()->where('campaign_code', $campaign->code)->pluck('wa_message_id', 'phone');
        $before = Enquiry::withoutGlobalScopes()->count();

        // a campaign reply: the existing enquiry is used, not a new WhatsApp one
        $this->webhook($account, [$this->inbound('919876500021', 'wamid.ZQD1', 'Yes', $wamids['919876500021'])])->assertOk();
        $c = WabaConversation::query()->where('account_code', $account->code)->where('phone', '919876500021')->firstOrFail();
        $this->assertSame([$refs->toReference((int) $existing->id), 'EXISTING'], [$c->enquiry_ref, $c->link_kind]);
        $this->assertSame($refs->toReference((int) $existing->id), WabaCampaignRecipient::query()->where('campaign_code', $campaign->code)->where('phone', '919876500021')->value('enquiry_ref'));

        // no campaign to this number, but an enquiry exists: linked instead of left unassigned
        app(WhatsappEnquiryService::class)->createCampaignEnquiry('ZQ-OTHER', '9876500023', 'Known Customer');
        $this->webhook($account, [$this->inbound('919876500023', 'wamid.ZQD2', 'Hi')])->assertOk();
        $known = WabaConversation::query()->where('account_code', $account->code)->where('phone', '919876500023')->firstOrFail();
        $this->assertSame(['LINKED', 'EXISTING'], [$known->link_status, $known->link_kind]);
        $this->assertSame($before + 1, Enquiry::withoutGlobalScopes()->count(), 'only the test set-up opened an enquiry');
    }
}
