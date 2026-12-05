<?php

declare(strict_types=1);

namespace Tests\Feature\Waba;

use App\Models\Comms\CommOutbox;
use App\Models\Comms\CommSandbox;
use App\Models\Waba\WabaAccount;
use App\Models\Waba\WabaConversation;
use App\Models\Waba\WabaMessage;
use App\Services\Platform\Comms\ContactService;
use App\Services\Platform\Settings\SettingsService;
use App\Support\Facades\Chat;
use App\Support\Facades\WhatsApp;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * DEC-292: the `WhatsApp` facade is the only WhatsApp entry point for feature code and sends through the WABA module —
 * outbox audit row, WABA conversation + message, template by name or code, the 24-hour window, opt-out (STOP on the
 * WABA webhook), the record's timeline event, delivery statuses back on the outbox row; DEC-293 spoof (sandbox) until the
 * account / template is ready.
 */
class WhatsAppFacadeTest extends TestCase
{
    use DatabaseTransactions, WabaFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        WabaAccount::query()->update(['is_active' => false]);   // the facade picks the test account
        app(SettingsService::class)->set('whatsapp.spoof', 'off');   // real sends (faked provider); the spoof has its own test
        $this->actAs($this->superadmin());
        $this->fakeMeta();
    }

    public function test_a_template_send_writes_the_outbox_row_and_the_waba_conversation_and_follows_delivery(): void
    {
        $account = $this->account();
        $template = $this->template($account, ['category' => 'UTILITY', 'name' => 'zq_quote_ready', 'body_text' => 'Hello {{1}}, quote {{2}} is ready.']);

        $sent = WhatsApp::send(['to' => '+91 98765 00071', 'template' => 'zq_quote_ready', 'vars' => ['Amit', 'XQ-7']]);

        $this->assertTrue($sent->ok, $sent->message);
        $message = WabaMessage::query()->findOrFail($sent->get('message_id'));
        $this->assertSame(['OUT', 'template', 'zq_quote_ready', 'Hello Amit, quote XQ-7 is ready.'], [$message->direction, $message->type, $message->template_name, $message->body]);
        $this->assertSame($account->code, WabaConversation::query()->where('code', $sent->get('conversation_code'))->value('account_code'));
        $outbox = CommOutbox::query()->findOrFail($sent->get('outbox_id'));
        $this->assertSame(['WHATSAPP', 'SENT', $message->wa_message_id, $template->code, '+919876500071'],
            [$outbox->channel, $outbox->status, $outbox->provider_message_id, $outbox->template_code, $outbox->to_address]);
        $this->assertSame([['to' => '919876500071']], array_map(fn ($m) => ['to' => $m['to']], $this->sentMessages()));

        // the provider's delivery status reaches the WABA message and the outbox row
        $this->webhook($account, statuses: [['id' => $message->wa_message_id, 'status' => 'delivered', 'recipient_id' => '919876500071', 'timestamp' => (string) now()->timestamp]])->assertOk();
        $this->assertSame(['DELIVERED', 'DELIVERED'], [$message->refresh()->status, $outbox->refresh()->status]);
    }

    public function test_free_text_needs_the_window_and_a_template_must_be_approved(): void
    {
        $account = $this->account();
        $this->template($account, ['name' => 'zq_pending', 'status' => 'PENDING']);

        $this->assertSame('SESSION_CLOSED', WhatsApp::send(['to' => '9876500072', 'text' => 'Hi'])->code);
        $this->assertSame('TEMPLATE_NOT_FOUND', WhatsApp::send(['to' => '9876500072', 'template' => 'zq_pending'])->code);

        // the customer wrote: free text is allowed for 24 hours
        $this->webhook($account, [$this->inbound('919876500072', 'wamid.ZQF1', 'Price?')])->assertOk();
        $sent = WhatsApp::send(['to' => '9876500072', 'text' => 'Rs 9.5 lakh on road']);
        $this->assertTrue($sent->ok, $sent->message);
        $this->assertSame(1, WabaConversation::query()->where('account_code', $account->code)->where('phone', '919876500072')->count(), 'one conversation per number');
    }

    public function test_stop_on_the_waba_webhook_opts_the_number_out_of_every_send(): void
    {
        $account = $this->account();
        $this->template($account, ['name' => 'zq_after_stop']);
        $this->webhook($account, [$this->inbound('919876500073', 'wamid.ZQS1', 'STOP')])->assertOk();

        $this->assertTrue(app(ContactService::class)->suppressed('WHATSAPP', '+919876500073'));
        $this->assertSame('CONSENT_DENIED', WhatsApp::send(['to' => '9876500073', 'template' => 'zq_after_stop', 'vars' => ['x']])->code);
        $this->assertSame([], $this->sentMessages());
    }

    public function test_a_send_about_a_record_lands_on_its_timeline_and_no_account_is_refused(): void
    {
        $account = $this->account();
        $this->template($account, ['category' => 'UTILITY', 'name' => 'zq_timeline']);
        $conversation = $this->conversationRow($account, ['phone' => '919876500074']);

        $sent = WhatsApp::send(['to' => '9876500074', 'template' => 'zq_timeline', 'vars' => ['Neha'], 'ref_type' => 'WA_CHAT', 'ref_id' => $conversation->id]);
        $this->assertTrue($sent->ok, $sent->message);
        $this->assertTrue(collect(Chat::events($conversation))->contains('action', 'WHATSAPP_SENT'));

        WabaAccount::query()->update(['is_active' => false]);
        $this->assertSame('NO_ACCOUNT', WhatsApp::send(['to' => '9876500074', 'template' => 'zq_timeline'])->code);
    }

    /** DEC-293: until the template is approved (auto) — or always (on) — the message is recorded in the sandbox, never sent. */
    public function test_the_spoof_records_in_the_sandbox_until_the_template_is_approved(): void
    {
        $settings = app(SettingsService::class);
        $settings->set('whatsapp.spoof', 'auto');
        $account = $this->account();
        $this->template($account, ['category' => 'UTILITY', 'name' => 'zq_real']);

        $spoofed = WhatsApp::send(['to' => '9876500075', 'template' => 'notify_generic', 'vars' => ['Booking confirmed', 'XB-9']]);
        $this->assertTrue($spoofed->ok, $spoofed->message);
        $this->assertTrue($spoofed->get('spoofed'));
        $outbox = CommOutbox::query()->findOrFail($spoofed->get('outbox_id'));
        $this->assertSame(['spoof', 'DELIVERED'], [$outbox->driver, $outbox->status]);
        $sandbox = CommSandbox::query()->where('outbox_id', $outbox->id)->firstOrFail();
        $this->assertSame(['WHATSAPP', '[notify_generic] Booking confirmed · XB-9'], [$sandbox->channel, $sandbox->payload['rendered']]);
        $this->assertSame([], $this->sentMessages(), 'nothing reached the provider');
        $this->assertFalse(WabaMessage::query()->where('account_code', $account->code)->exists(), 'not in the WhatsApp inbox');

        // an approved template goes out for real under auto
        $this->assertNull(WhatsApp::send(['to' => '9876500075', 'template' => 'zq_real', 'vars' => ['x']])->get('spoofed'));

        // on: every send is spoofed; no account at all is spoofed under auto too
        $settings->set('whatsapp.spoof', 'on');
        $this->assertTrue(WhatsApp::send(['to' => '9876500076', 'template' => 'zq_real', 'vars' => ['y']])->get('spoofed'));
        $settings->set('whatsapp.spoof', 'auto');
        WabaAccount::query()->update(['is_active' => false]);
        $this->assertTrue(WhatsApp::send(['to' => '9876500077', 'template' => 'notify_generic', 'vars' => ['z']])->get('spoofed'));
        $this->assertCount(1, $this->sentMessages());
    }
}
