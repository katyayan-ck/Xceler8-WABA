<?php

namespace Tests\Feature\Waba;

use App\Models\CRM\Enquiry;
use App\Models\Waba\WabaConversation;
use App\Services\Waba\WabaEnquiryLinkService;
use App\Services\Waba\WabaInboxService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * DEC-359 (WhatsApp meeting 05-12, to-do 1.129): the WhatsApp Replies screen — the inbox tab of chats without an enquiry
 * and the quick enquiry that opens one (or links the number's existing enquiry, MOM 4).
 */
class WhatsappRepliesTest extends TestCase
{
    use DatabaseTransactions, WabaFixtures;

    private string $mobile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->superadmin(), 'backpack');
        $this->mobile = '9'.random_int(100000000, 999999999);
    }

    private function chat(): WabaConversation
    {
        return app(WabaInboxService::class)->conversation($this->account(), '91'.$this->mobile, 'Ravi Kumar');
    }

    public function test_the_replies_tab_lists_only_chats_without_an_enquiry(): void
    {
        $inbox = app(WabaInboxService::class);
        $free = $this->chat();
        $linked = $inbox->conversation($this->account(), '91'.'8'.random_int(100000000, 999999999));
        $inbox->setLink($linked, ['enquiry_ref' => 'XENQ-1', 'link_status' => 'LINKED']);

        $codes = $inbox->applyTab(WabaConversation::query(), 'replies')->pluck('code')->all();

        $this->assertContains($free->code, $codes);
        $this->assertNotContains($linked->code, $codes);
        $this->assertArrayHasKey('replies', $inbox->tabCounts(WabaConversation::query()));
    }

    public function test_the_quick_enquiry_opens_a_whatsapp_enquiry_and_links_the_chat(): void
    {
        $chat = $this->chat();

        $enquiry = app(WabaEnquiryLinkService::class)->openEnquiry($chat, ['name' => 'Ravi Kumar', 'segment_code' => 'PV', 'remarks' => 'Asked for a price'], $this->superadmin());

        $this->assertSame($this->mobile, $enquiry->mobile);
        $this->assertSame('WHATSAPP', $enquiry->source_code);
        $this->assertSame('WhatsApp direct message', $enquiry->wapp_campaign_name);
        $chat->refresh();
        $this->assertSame(['XENQ-'.$enquiry->id, 'LINKED', 'FRESH'], [$chat->enquiry_ref, $chat->link_status, $chat->link_kind]);

        $this->expectException(ValidationException::class);   // already linked: never a second enquiry
        app(WabaEnquiryLinkService::class)->openEnquiry($chat, ['name' => 'Ravi Kumar'], $this->superadmin());
    }

    public function test_a_number_that_already_has_an_enquiry_is_linked_to_it(): void
    {
        $existing = Enquiry::withoutDataScope()->create(['enquiry_no' => 'EN-WR-'.uniqid(), 'mobile' => $this->mobile, 'current_origin' => 'Xceler8', 'is_active' => 1]);
        $chat = $this->chat();

        $enquiry = app(WabaEnquiryLinkService::class)->openEnquiry($chat, ['name' => 'Ravi Kumar'], $this->superadmin());

        $this->assertSame($existing->id, $enquiry->id);
        $this->assertSame('EXISTING', $chat->refresh()->link_kind);
    }

    public function test_the_screen_posts_the_quick_enquiry(): void
    {
        $chat = $this->chat();

        $this->get(route('waba.inbox.show', $chat->code))->assertOk()->assertSee('wabaQuickEnquiry', false);
        $this->post(route('waba.inbox.enquiry', $chat->code), ['name' => 'Ravi Kumar'])->assertRedirect(route('waba.inbox.show', $chat->code));
        $this->assertNotNull($chat->refresh()->enquiry_ref);
        $this->get(route('waba.inbox.show', $chat->code))->assertOk()->assertDontSee('wabaQuickEnquiry', false);
    }
}
