<?php

namespace Tests\Feature\Waba;

use App\Jobs\Waba\WabaSendCampaignJob;
use App\Models\Module\Booking\Booking;
use App\Models\Module\Booking\BookingRto;
use App\Models\Vehicle\Segment;
use App\Models\Waba\WabaCampaign;
use App\Models\Waba\WabaCampaignRecipient;
use App\Services\Platform\Settings\SettingsService;
use App\Services\Sales\Booking\Records\RtoRecordService;
use App\Services\Vehicle\SegmentService;
use App\Services\Waba\WabaCampaignService;
use App\Services\Waba\WabaEventMessageService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * DEC-370 (WhatsApp meeting 05-12, to-do 1.134): customer event messages — off until switched on in Settings
 * `whatsapp.event_messages`; sent from the booking segment's Sales number with an approved template, grouped as one
 * date-wise campaign per event by the system user, once per booking.
 */
class WabaEventMessageTest extends TestCase
{
    use DatabaseTransactions, WabaFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->fakeMeta();
    }

    /** An unsaved booking row (the service only reads it). */
    private function booking(int $id, string $segment = 'ZQNONE', string $mobile = '+91 98765 00071'): Booking
    {
        return (new Booking)->forceFill(['id' => $id, 'name' => 'Amit Test', 'mobile' => $mobile,
            'segment_code' => $segment, 'votf_no' => 'VOTF-ZQ'.$id, 'model_code' => 'ZQMODEL']);
    }

    /** Switch an event on with a template name. */
    private function switchOn(string $event, string $template): void
    {
        app(SettingsService::class)->set('whatsapp.event_messages', [$event => ['on' => true, 'template' => $template]]);
    }

    public function test_every_event_is_off_by_default_and_nothing_is_queued(): void
    {
        $service = app(WabaEventMessageService::class);

        foreach (array_keys(WabaEventMessageService::EVENTS) as $event) {
            $this->assertFalse($service->enabled($event), $event);
        }
        $this->assertNull($service->send(WabaEventMessageService::BOOKING_CONFIRMATION, $this->booking(990000071)));
        $this->assertSame(0, WabaCampaign::query()->whereNotNull('event_code')->whereDate('created_at', today())->count());
    }

    public function test_a_switched_on_event_goes_into_todays_campaign_once_per_booking_from_the_segment_number(): void
    {
        $default = $this->account();
        $segmentAccount = $this->account(['name' => 'ZQ Segment Sales']);
        $template = $this->template($segmentAccount);
        $this->template($default, ['name' => $template->name]);
        app(SettingsService::class)->set('whatsapp.default_account', $default->code);
        $segment = Segment::query()->orderBy('id')->firstOrFail();
        app(SegmentService::class)->update($segment, ['sales_waba_id' => $segmentAccount->phone_number_id]);
        $this->switchOn(WabaEventMessageService::BOOKING_CONFIRMATION, $template->name);
        $service = app(WabaEventMessageService::class);

        $first = $service->send(WabaEventMessageService::BOOKING_CONFIRMATION, $this->booking(990000072, $segment->code));
        $second = $service->send(WabaEventMessageService::BOOKING_CONFIRMATION, $this->booking(990000073, $segment->code));

        $this->assertInstanceOf(WabaCampaignRecipient::class, $first);
        $this->assertSame(['919876500071', 'PENDING', 'BOOKING:990000072', 'VOTF-ZQ990000072'],
            [$first->phone, $first->status, $first->data['_ref'], $first->data['booking']]);
        $this->assertNotNull($second);
        $this->assertNotSame($first->campaign_code, $second->campaign_code, 'the same customer twice in a day: a second campaign');
        $other = $service->send(WabaEventMessageService::BOOKING_CONFIRMATION, $this->booking(990000076, $segment->code, '9876500076'));
        $this->assertSame($first->campaign_code, $other?->campaign_code, 'one campaign per event, account and day');
        $campaign = WabaCampaign::query()->where('code', $first->campaign_code)->firstOrFail();
        $this->assertSame([WabaEventMessageService::BOOKING_CONFIRMATION, $segmentAccount->code, 'EVENT', 'RUNNING', 2],
            [$campaign->event_code, $campaign->account_code, $campaign->contact_source, $campaign->status, (int) $campaign->total_count]);
        $this->assertStringStartsWith('Booking confirmation · '.now()->format('d-m-Y'), $campaign->name);
        $this->assertSame((int) config('app.system_user_id'), (int) $campaign->created_by, 'sent by the system user');
        Queue::assertPushed(WabaSendCampaignJob::class);

        $this->assertNull($service->send(WabaEventMessageService::BOOKING_CONFIRMATION, $this->booking(990000072, $segment->code)), 'never twice for one booking');
        $this->assertSame(2, WabaCampaignRecipient::query()->where('campaign_code', $campaign->code)->count());
    }

    public function test_a_template_that_is_not_approved_or_needs_a_photo_sends_nothing(): void
    {
        $account = $this->account();
        app(SettingsService::class)->set('whatsapp.default_account', $account->code);
        $pending = $this->template($account, ['status' => 'PENDING']);
        $this->switchOn(WabaEventMessageService::BOOKING_CONFIRMATION, $pending->name);

        $this->assertNull(app(WabaEventMessageService::class)->send(WabaEventMessageService::BOOKING_CONFIRMATION, $this->booking(990000074)));

        $photo = $this->template($account, ['header_type' => 'IMAGE']);
        $this->switchOn(WabaEventMessageService::DELIVERY_CONGRATS, $photo->name);
        $this->assertNull(app(WabaEventMessageService::class)->send(WabaEventMessageService::DELIVERY_CONGRATS, $this->booking(990000075)), 'no delivery photo stored');
        $this->assertSame(0, WabaCampaign::query()->whereNotNull('event_code')->where('account_code', $account->code)->count());
    }

    /** BUG-347: RC information goes once per booking, so it waits for the RTO save that fills the registration number. */
    public function test_rc_information_waits_for_the_registration_number(): void
    {
        $account = $this->account();
        app(SettingsService::class)->set('whatsapp.default_account', $account->code);
        $this->switchOn(WabaEventMessageService::RC_INFORMATION, $this->template($account)->name);
        $service = app(WabaEventMessageService::class);

        $before = $service->send(WabaEventMessageService::RC_INFORMATION, $this->booking(990000077));
        $this->assertNull($before, 'no RTO row yet');

        app(RtoRecordService::class)->save(BookingRto::firstOrNew(['bid' => 990000077])->fill(['vh_rgn_no' => 'RJ07ZQ1234']));
        $sent = app(WabaEventMessageService::class)->send(WabaEventMessageService::RC_INFORMATION, $this->booking(990000077));
        $this->assertNotNull($sent);
        $this->assertSame('RJ07ZQ1234', $sent->data['registration']);
    }

    /**
     * BUG-346: a message added to a campaign that is still RUNNING (its job may be finishing) queues a send job of its
     * own, and the campaign completes only once nothing is pending.
     */
    public function test_a_message_added_to_a_running_campaign_is_still_sent(): void
    {
        $account = $this->account();
        app(SettingsService::class)->set('whatsapp.default_account', $account->code);
        $this->switchOn(WabaEventMessageService::BOOKING_CONFIRMATION, $this->template($account)->name);
        $service = app(WabaEventMessageService::class);

        $first = $service->send(WabaEventMessageService::BOOKING_CONFIRMATION, $this->booking(990000078));
        $second = $service->send(WabaEventMessageService::BOOKING_CONFIRMATION, $this->booking(990000079, 'ZQNONE', '9876500079'));
        $this->assertSame($first?->campaign_code, $second?->campaign_code);
        Queue::assertPushed(WabaSendCampaignJob::class, 2);

        $campaigns = app(WabaCampaignService::class);
        $runs = 0;
        do {
            $outcome = $campaigns->sendNextBatch($first->campaign_code);
        } while ($outcome === 'more' && ++$runs < 5);   // what the queued jobs do, run here in order
        $this->assertSame(['SENT', 'SENT'], [$first->fresh()->status, $second->fresh()->status]);
        $this->assertSame('COMPLETED', WabaCampaign::query()->where('code', $first->campaign_code)->value('status'));
    }
}
