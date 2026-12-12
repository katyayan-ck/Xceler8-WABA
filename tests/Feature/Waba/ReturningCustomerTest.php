<?php

namespace Tests\Feature\Waba;

use App\Models\CRM\Enquiry;
use App\Models\Waba\WabaCampaignRecipient;
use App\Models\Waba\WabaConversation;
use App\Services\EnquiryReferenceService;
use App\Services\Sales\Enquiry\WhatsappEnquiryService;
use App\Services\Waba\WabaEnquiryLinkService;
use App\Services\Waba\WabaInboxService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * DEC-362 (WhatsApp meeting 05-12, to-do 1.131): a customer who comes back after a lost / dropped / delivered enquiry
 * gets a fresh enquiry — the old one is never reused (MOM point 4 now counts open enquiries only).
 */
class ReturningCustomerTest extends TestCase
{
    use DatabaseTransactions, WabaFixtures;

    private string $mobile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->superadmin(), 'backpack');
        $this->fakeMeta();
        $this->mobile = '9'.random_int(100000000, 999999999);
    }

    /** @param array<string, mixed> $attrs */
    private function enquiry(array $attrs = []): Enquiry
    {
        return Enquiry::withoutDataScope()->create($attrs + ['enquiry_no' => 'EN-RC-'.uniqid(), 'mobile' => $this->mobile, 'current_origin' => 'Xceler8', 'is_active' => 1]);
    }

    public function test_only_an_open_enquiry_counts_as_the_numbers_enquiry(): void
    {
        $service = app(WhatsappEnquiryService::class);
        $lost = $this->enquiry(['stage' => 'Lost']);
        $this->enquiry(['stage' => 'DELIVERED']);
        $this->enquiry(['is_active' => 0]);

        $this->assertNull($service->existingForMobile($this->mobile), 'lost, delivered and inactive enquiries are not reused');
        $this->assertFalse($service->isOpen($lost));

        $booked = $this->enquiry(['stage' => 'Booked']);
        $this->assertSame($booked->id, $service->existingForMobile('+91 '.$this->mobile)?->id, 'a booked enquiry is still open');
        $this->assertTrue($service->isOpen($booked));
    }

    public function test_a_campaign_push_for_a_lost_customer_opens_a_fresh_enquiry(): void
    {
        $lost = $this->enquiry(['stage' => 'Lost']);

        $fresh = app(WhatsappEnquiryService::class)->createCampaignEnquiry('ZQ-RC-1', $this->mobile, 'ZQ Returning');

        $this->assertNotSame($lost->id, $fresh->id);
        $this->assertSame('Lost', $lost->refresh()->stage, 'the old enquiry is left as it is');
    }

    public function test_a_chat_linked_to_a_lost_enquiry_is_relinked_to_a_fresh_one_on_the_next_campaign_reply(): void
    {
        $account = $this->account();
        $refs = app(EnquiryReferenceService::class);
        $lost = $this->enquiry(['stage' => 'Lost']);
        $campaign = $this->sentCampaign($account, $this->template($account), $this->mobile.', ZQ Returning');
        $chat = app(WabaInboxService::class)->conversation($account, '91'.$this->mobile, 'ZQ Returning');
        app(WabaInboxService::class)->setLink($chat, ['enquiry_ref' => $refs->toReference((int) $lost->id), 'link_status' => 'LINKED', 'link_kind' => 'EXISTING']);
        $wamid = (string) WabaCampaignRecipient::query()->where('campaign_code', $campaign->code)->value('wa_message_id');

        // DEC-369: a reply that is not "Interested" drops the closed link and waits on the Replies tab
        $this->webhook($account, [$this->inbound('91'.$this->mobile, 'wamid.ZQRC0', 'What is this?', $wamid)])->assertOk();
        $waiting = WabaConversation::query()->where('code', $chat->code)->firstOrFail();
        $this->assertSame([null, 'UNMATCHED'], [$waiting->enquiry_ref, $waiting->link_status]);
        $this->assertStringContainsString($refs->toReference((int) $lost->id), (string) $waiting->link_note);

        $this->webhook($account, [$this->inbound('91'.$this->mobile, 'wamid.ZQRC1', 'Interested', $wamid)])->assertOk();

        $chat = WabaConversation::query()->where('code', $chat->code)->firstOrFail();
        $this->assertNotSame($refs->toReference((int) $lost->id), $chat->enquiry_ref);
        $this->assertSame('FRESH', $chat->link_kind);
        $this->assertSame($this->mobile, Enquiry::withoutGlobalScopes()->findOrFail($refs->fromReference($chat->enquiry_ref))->mobile);
    }

    public function test_the_quick_enquiry_opens_a_fresh_one_when_the_linked_enquiry_is_lost(): void
    {
        $refs = app(EnquiryReferenceService::class);
        $lost = $this->enquiry(['stage' => 'Dropped']);
        $chat = app(WabaInboxService::class)->conversation($this->account(), '91'.$this->mobile, 'ZQ Returning');
        app(WabaInboxService::class)->setLink($chat, ['enquiry_ref' => $refs->toReference((int) $lost->id), 'link_status' => 'LINKED', 'link_kind' => 'EXISTING']);

        $fresh = app(WabaEnquiryLinkService::class)->openEnquiry($chat, ['name' => 'ZQ Returning'], $this->superadmin());

        $this->assertNotSame($lost->id, $fresh->id);
        $this->assertSame(['XENQ-'.$fresh->id, 'FRESH'], [$chat->refresh()->enquiry_ref, $chat->link_kind]);
    }
}
