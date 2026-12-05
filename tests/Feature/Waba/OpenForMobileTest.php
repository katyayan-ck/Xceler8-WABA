<?php

namespace Tests\Feature\Waba;

use App\Models\CRM\Enquiry;
use App\Services\Sales\Enquiry\WhatsappEnquiryService;
use App\Services\Waba\WabaEnquiryLinkService;
use App\Services\Waba\WabaInboxService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * DEC-356 (WhatsApp meeting 05-12): `openForMobile()` — open enquiries of a mobile in every segment (active, stage not
 * Lost / Dropped / Delivered) and the number's WhatsApp conversation with its 24-hour window.
 */
class OpenForMobileTest extends TestCase
{
    use DatabaseTransactions, WabaFixtures;

    private WhatsappEnquiryService $enquiries;

    private string $mobile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->superadmin(), 'backpack');
        $this->enquiries = app(WhatsappEnquiryService::class);
        $this->mobile = '9'.random_int(100000000, 999999999);
    }

    /** An enquiry of the test mobile, written straight to the table (fixture only). */
    private function enquiry(array $attrs): Enquiry
    {
        return Enquiry::withoutDataScope()->create(array_merge([
            'enquiry_no' => 'EN-OFM-'.uniqid(), 'mobile' => $this->mobile, 'current_origin' => 'Xceler8', 'is_active' => 1,
        ], $attrs));
    }

    public function test_a_number_without_enquiries_or_chats_has_nothing_open(): void
    {
        $result = $this->enquiries->openForMobile($this->mobile);

        $this->assertSame(['mobile' => $this->mobile, 'has_open' => false, 'enquiries' => [], 'conversation' => null], $result);
        $this->assertFalse($this->enquiries->openForMobile('  ')['has_open'], 'a blank number is never open');
    }

    public function test_the_newest_open_enquiry_of_each_segment_is_returned_and_closed_ones_are_left_out(): void
    {
        $this->enquiry(['segment_code' => 'PV', 'stage' => 'Hot']);
        $newestPv = $this->enquiry(['segment_code' => 'PV', 'stage' => 'Booked', 'x8_sc_code' => 'EMP-SC', 'assigned_cre_code' => 'EMP-CRE']);
        $cv = $this->enquiry(['segment_code' => 'CV', 'stage' => null]);
        $this->enquiry(['segment_code' => 'LMM', 'stage' => 'Lost']);
        $this->enquiry(['segment_code' => 'LMM', 'stage' => 'DROPPED']);
        $this->enquiry(['segment_code' => 'SRV', 'stage' => 'Delivered']);
        $this->enquiry(['segment_code' => 'INS', 'stage' => 'Hot', 'is_active' => 0]);

        $result = $this->enquiries->openForMobile('+91 '.substr($this->mobile, 0, 5).'-'.substr($this->mobile, 5));

        $this->assertTrue($result['has_open']);
        $this->assertSame([$cv->id, $newestPv->id], array_column($result['enquiries'], 'id'), 'one per segment, newest first; booked is open');
        $pv = $result['enquiries'][1];
        $this->assertSame(['PV', 'Booked', 'EMP-SC', 'EMP-CRE'], [$pv['segment_code'], $pv['stage'], $pv['consultant_code'], $pv['cre_code']]);
        $this->assertSame('XENQ-'.$newestPv->id, $pv['ref']);
        $this->assertSame($result['enquiries'], $this->enquiries->openForMobile('0'.$this->mobile)['enquiries'], 'any mobile format');
    }

    public function test_the_conversation_reports_whether_its_24_hour_window_is_open(): void
    {
        $conversation = app(WabaInboxService::class)->conversation($this->account(), '91'.$this->mobile);
        $conversation->last_inbound_at = now()->subHours(2);
        $conversation->save();

        $open = $this->enquiries->openForMobile($this->mobile)['conversation'];
        $this->assertSame($conversation->code, $open['code']);
        $this->assertTrue($open['window_open']);
        $this->assertNotNull($open['window_ends_at']);

        $conversation->last_inbound_at = now()->subHours(30);
        $conversation->save();
        $closed = app(WabaEnquiryLinkService::class)->openForMobile($this->mobile)['conversation'];
        $this->assertFalse($closed['window_open']);
        $this->assertNull($closed['window_ends_at']);
    }
}
