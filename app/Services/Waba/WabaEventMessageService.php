<?php

declare(strict_types=1);

namespace App\Services\Waba;

use App\Models\CRM\Enquiry;
use App\Models\Module\Booking\Booking;
use App\Models\Module\Booking\BookingDelivery;
use App\Models\Module\Booking\BookingRto;
use App\Models\Waba\WabaAccount;
use App\Models\Waba\WabaCampaignRecipient;
use App\Models\Waba\WabaTemplate;
use App\Services\OrgService;
use App\Services\Platform\Comms\Drivers\WhatsApp\WhatsAppCloudDriver;
use App\Services\Platform\Comms\WhatsAppService;
use App\Services\Platform\Docs\DocsService;
use App\Services\Platform\Settings\SettingsService;
use App\Services\Sales\Enquiry\WhatsappEnquiryService;
use App\Services\Vehicle\SegmentService;
use App\Services\Vehicle\VehicleService;
use Illuminate\Support\Facades\Log;

/**
 * Event messages to the customer on WhatsApp (DEC-370, WhatsApp meeting 05-12, to-do 1.134): booking confirmation,
 * vehicle received (GRN), RC information and delivery congratulations with the photo.
 *
 * - Each event is switched on in Settings `whatsapp.event_messages` (`{EVENT: {on: bool, template: "approved name"}}`);
 *   all are off until Meta approves the templates and the owner switches them on.
 * - Sent from the booking segment's Sales number (Segments `sales_waba_id`, DEC-270), else the default account; only an
 *   APPROVED template of that account.
 * - Grouped as date-wise campaigns (`WabaCampaignService::eventRecipient()`): one per event, account and day, by the
 *   system user; one message per booking and event.
 * - Never throws: a message that cannot go is logged and skipped (the booking save is never blocked).
 *
 *   app(WabaEventMessageService::class)->send(WabaEventMessageService::RC_INFORMATION, $booking);
 */
class WabaEventMessageService
{
    public const BOOKING_CONFIRMATION = 'BOOKING_CONFIRMATION';

    public const VEHICLE_RECEIVED = 'VEHICLE_RECEIVED';

    public const RC_INFORMATION = 'RC_INFORMATION';

    public const DELIVERY_CONGRATS = 'DELIVERY_CONGRATS';

    /** Event => the campaign name of its date-wise campaigns. */
    public const EVENTS = [
        self::BOOKING_CONFIRMATION => 'Booking confirmation',
        self::VEHICLE_RECEIVED => 'Vehicle received',
        self::RC_INFORMATION => 'RC information',
        self::DELIVERY_CONGRATS => 'Delivery congratulations',
    ];

    /** The delivery photo sent with the congratulations (BookingDeliveryService::PHOTO_COLLECTIONS). */
    private const DELIVERY_PHOTO = 'delivery_ceremony_with_customer';

    /** Inject the settings, campaign, account and vehicle services. */
    public function __construct(
        private readonly SettingsService $settings,
        private readonly WabaCampaignService $campaigns,
        private readonly WhatsAppService $whatsapp,
        private readonly SegmentService $segments,
        private readonly VehicleService $vehicles,
    ) {}

    /**
     * Whether an event is switched on and names a template (Settings `whatsapp.event_messages`).
     *
     *   app(WabaEventMessageService::class)->enabled('RC_INFORMATION');   // false until the owner switches it on
     */
    public function enabled(string $event): bool
    {
        $entry = $this->entry($event);

        return $entry !== null && (bool) ($entry['on'] ?? false) && trim((string) ($entry['template'] ?? '')) !== '';
    }

    /**
     * Send one event's message for a booking when the event is on — the queued recipient, or null when off, not
     * possible (no mobile / account / approved template / photo) or already sent for this booking.
     */
    public function send(string $event, Booking $booking): ?WabaCampaignRecipient
    {
        if (! isset(self::EVENTS[$event]) || ! $this->enabled($event)) {
            return null;
        }
        try {
            $mobile = WhatsappEnquiryService::normaliseMobile((string) ($booking->getAttribute('mobile')
                ?: Enquiry::withoutGlobalScopes()->where('enquiry_no', (string) $booking->getAttribute('enq_no'))->value('mobile')));
            if (preg_match('/^[6-9]\d{9}$/', $mobile) !== 1) {
                return $this->skip($event, $booking, 'no valid customer mobile');
            }
            $account = $this->account((string) $booking->getAttribute('segment_code'));
            if ($account === null) {
                return $this->skip($event, $booking, 'no active WhatsApp account');
            }
            $name = (string) ($this->entry($event)['template'] ?? '');
            $template = WabaTemplate::query()->where('account_code', $account->code)->where('status', 'APPROVED')
                ->where(fn ($q) => $q->where('name', $name)->orWhere('code', $name))->first();
            if ($template === null) {
                return $this->skip($event, $booking, 'template "'.$name.'" is not APPROVED on '.$account->code);
            }
            $data = ['_ref' => 'BOOKING:'.$booking->getKey()] + $this->values($booking);
            if ($event === self::RC_INFORMATION && $data['registration'] === '-') {
                // BUG-347: "RTO done" can come before the number; it goes once, so wait for the save that fills it
                return $this->skip($event, $booking, 'no registration number yet');
            }
            if ($template->hasMediaHeader()) {
                $mediaId = $event === self::DELIVERY_CONGRATS ? $this->deliveryPhoto($booking, $account) : null;
                if ($mediaId === null) {
                    return $this->skip($event, $booking, 'the template has a media header and there is no photo');
                }
                $data['_header_media_id'] = $mediaId;
            }

            return $this->campaigns->eventRecipient($event, self::EVENTS[$event], $account, $template, '91'.$mobile,
                (string) ($booking->getAttribute('name') ?: 'Customer'), $data);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * The placeholder values of a booking, by name (a template's named placeholders use these names; numbered ones take
     * them in this order): name, booking, model, variant, colour, registration, branch, date.
     *
     * @return array<string, string>
     */
    public function values(Booking $booking): array
    {
        $variant = $this->vehicles->resolve((string) ($booking->getAttribute('vehicle_oem_code') ?: $booking->getAttribute('variant_code')));
        $model = $variant?->vehicleModel;
        $branch = (string) $booking->getAttribute('branch_code');

        return array_map(fn ($v) => trim((string) $v), [
            'name' => $booking->getAttribute('name') ?: 'Customer',
            'booking' => $booking->getAttribute('votf_no') ?: $booking->getAttribute('enq_no') ?: 'B-'.$booking->getKey(),
            'model' => $model?->custom_name ?: $model?->name ?: $booking->getAttribute('model_code') ?: '-',
            'variant' => $variant?->custom_name ?: $booking->getAttribute('variant_code') ?: '-',
            'colour' => $variant?->color ?: $booking->getAttribute('color_code') ?: '-',
            'registration' => BookingRto::query()->where('bid', $booking->getKey())->value('vh_rgn_no') ?: '-',
            'branch' => $branch !== '' ? OrgService::branchName($branch) : '-',
            'date' => now()->format('d-m-Y'),
        ]);
    }

    /** The segment's Sales WhatsApp number (DEC-270), else the default account. */
    private function account(string $segmentCode): ?WabaAccount
    {
        $phoneNumberId = $segmentCode !== '' ? $this->segments->wabaId($segmentCode, 'SLS') : null;
        $account = $phoneNumberId ? WabaAccount::query()->where('is_active', true)->where('phone_number_id', $phoneNumberId)->first() : null;

        return $account ?? $this->whatsapp->account();
    }

    /** The delivery ceremony photo uploaded to Meta (its media id), or null. */
    private function deliveryPhoto(Booking $booking, WabaAccount $account): ?string
    {
        $delivery = BookingDelivery::query()->where('bid', $booking->getKey())->first();
        $doc = $delivery ? app(DocsService::class)->latestFor($delivery, self::DELIVERY_PHOTO) : null;
        $media = $doc?->media->first();
        if ($media === null || ! is_file($media->getPath())) {
            return null;
        }

        return app(WhatsAppCloudDriver::class)->uploadMedia($account, $media->getPath(), (string) $media->mime_type, (string) $media->file_name);
    }

    /**
     * One event's Settings entry, or null.
     *
     * @return array{on?: bool, template?: string}|null
     */
    private function entry(string $event): ?array
    {
        $all = (array) $this->settings->get('whatsapp.event_messages', []);
        $entry = $all[$event] ?? null;

        return is_array($entry) ? $entry : null;
    }

    /** Log a message that could not go and return null. */
    private function skip(string $event, Booking $booking, string $why): null
    {
        Log::info('WhatsApp event message not sent', ['event' => $event, 'booking_id' => $booking->getKey(), 'reason' => $why]);

        return null;
    }
}
