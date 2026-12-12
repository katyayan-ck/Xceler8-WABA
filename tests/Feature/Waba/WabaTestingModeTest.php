<?php

declare(strict_types=1);

namespace Tests\Feature\Waba;

use App\Models\Waba\WabaCampaign;
use App\Models\Waba\WabaCampaignRecipient;
use App\Models\Waba\WabaConversation;
use App\Models\Waba\WabaMessage;
use App\Services\Waba\WabaCampaignService;
use App\Support\Facades\Chat;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * 22-11-2026: WABA_MODE=testing sends every WhatsApp message to WABA_TEST_NUMBER only (campaigns, inbox replies,
 * templates, files, test sends) and nothing at all without that number; WABA_MODE=live sends to the customers.
 * Also: the inbox's internal notes are the platform Chat thread of the conversation (DEC-291).
 */
class WabaTestingModeTest extends TestCase
{
    use DatabaseTransactions, WabaFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->superadmin(), 'backpack');
        $this->fakeMeta();
    }

    public function test_testing_mode_sends_every_message_to_the_test_number_only(): void
    {
        config(['waba.mode' => 'testing', 'waba.test_number' => '98290 00001']);
        $account = $this->account();
        $template = $this->template($account);

        // campaign: three customers, every message to the test number
        $campaign = $this->sentCampaign($account, $template, "9876500001, Amit\n9876500002, Neha\n9876500003, Ravi");
        $this->assertSame(['919829000001'], array_values(array_unique(array_column($this->sentMessages(), 'to'))));
        $this->assertCount(3, $this->sentMessages());
        $this->assertSame(3, WabaCampaignRecipient::query()->where('campaign_code', $campaign->code)->where('status', 'SENT')->count());

        // inbox template, text and file
        $conversation = WabaConversation::query()->where('account_code', $account->code)->where('phone', '919876500001')->firstOrFail();
        $conversation->update(['last_inbound_at' => now()]);
        $this->post(route('waba.inbox.reply', $conversation->code), ['text' => 'Hello'])->assertRedirect();
        $this->post(route('waba.inbox.attach', $conversation->code), ['file' => UploadedFile::fake()->image('car.jpg')])->assertSessionHasNoErrors();
        $this->post(route('waba.inbox.template', $conversation->code), ['template_code' => $template->code, 'values' => ['body:1' => 'Amit']])->assertSessionHasNoErrors();
        $this->post(route('waba.campaigns.test', $campaign->code), ['test_phone' => '9876500009'])->assertRedirect();

        $this->assertSame(['919829000001'], array_values(array_unique(array_column($this->sentMessages(), 'to'))), 'no customer ever received anything');
        $this->assertCount(7, $this->sentMessages());
        // the thread keeps the customer, and says where the message really went
        $last = WabaMessage::query()->where('conversation_code', $conversation->code)->latest('id')->firstOrFail();
        $this->assertSame('919829000001', $last->payload['testing_to']);
        $this->get(route('waba.inbox.show', $conversation->code))->assertOk()->assertSee('Testing mode')->assertSee('Testing: sent to +919829000001');
    }

    public function test_testing_mode_without_a_test_number_sends_nothing(): void
    {
        config(['waba.mode' => 'testing', 'waba.test_number' => '']);
        $account = $this->account();
        $template = $this->template($account);
        $this->post(route('waba.campaigns.store'), ['name' => 'ZQ Blocked', 'account_code' => $account->code, 'template_code' => $template->code,
            'purpose_code' => 'NEW_ENQUIRY', 'contact_source' => 'PASTE', 'contacts_text' => '9876500001, Amit'])->assertRedirect();
        $campaign = WabaCampaign::query()->where('name', 'ZQ Blocked')->firstOrFail();

        $this->get(route('waba.campaigns.show', $campaign->code))->assertOk()->assertSee('WABA_TEST_NUMBER is missing');
        $this->post(route('waba.campaigns.launch', $campaign->code), ['mode' => 'now'])->assertSessionHasErrors('campaign');
        $this->assertSame('DRAFT', $campaign->refresh()->status);

        $conversation = $this->conversationRow($account, ['phone' => '919876500001', 'last_inbound_at' => now()]);
        $this->post(route('waba.inbox.reply', $conversation->code), ['text' => 'Hello'])->assertRedirect();
        $this->assertSame([], $this->sentMessages());
        $this->assertSame(0, WabaMessage::query()->where('conversation_code', $conversation->code)->count());

        // a campaign already running when the number disappears stops without sending
        $campaign->update(['status' => 'RUNNING']);
        app(WabaCampaignService::class)->sendNextBatch($campaign->code);
        $this->assertSame('FAILED', $campaign->refresh()->status);
        $this->assertSame([], $this->sentMessages());
    }

    public function test_live_mode_sends_to_the_customers(): void
    {
        config(['waba.mode' => 'live', 'waba.test_number' => '9829000001']);
        $account = $this->account();
        $this->sentCampaign($account, $this->template($account), "9876500001, Amit\n9876500002, Neha");
        $this->assertSame(['919876500001', '919876500002'], array_column($this->sentMessages(), 'to'));
    }

    /** DEC-291: the inbox's internal notes are the conversation's platform Chat thread (entity WA_CHAT). */
    public function test_inbox_internal_notes_are_the_platform_chat_thread(): void
    {
        $conversation = $this->conversationRow($this->account(), ['phone' => '919876500066']);
        Chat::remark($conversation, 'ZQ internal note', actorId: $this->superadmin()->id);

        $this->get(route('waba.inbox.show', $conversation->code))->assertOk()->assertSee('Internal notes')->assertSee('ZQ internal note');
    }
}
