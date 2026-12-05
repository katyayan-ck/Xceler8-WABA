<?php

declare(strict_types=1);

namespace App\Services\Sales\Feedback;

use App\Models\CRM\CrmFeedback;
use App\Models\CRM\Enquiry;
use App\Models\CRM\TestDrive;
use App\Models\Module\Booking\Booking;
use App\Models\Module\Booking\BookingDelivery;
use App\Services\Sales\Booking\BookingStatusService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * The records each CRM feedback survey is taken on (DEC-148) and how a row is shown. Every query goes through the
 * subject model, so the user's data scope applies:
 *  - ENQUIRY: enquiries except walk-in (`enquiry_type` WALK_IN has its own questions, not given yet);
 *  - TEST_DRIVE: every test drive (as the CRM New Test Drive list);
 *  - BOOKING_CANCELLATION: bookings Cancelled, Refund Queued, Refunded or Refund Rejected (3, 4, 5, 7);
 *  - POST_DELIVERY: invoiced bookings with a completed delivery (as the CRM New Vehicle Delivery list).
 */
class FeedbackSubjects
{
    /** Survey slug in URLs => survey code. */
    public const SLUGS = ['enquiry' => 'ENQUIRY', 'test-drive' => 'TEST_DRIVE', 'cancelled-booking' => 'BOOKING_CANCELLATION', 'vehicle-delivery' => 'POST_DELIVERY'];

    /** The survey code of a URL slug. */
    public static function survey(string $slug): string
    {
        return self::SLUGS[$slug] ?? throw new InvalidArgumentException("Unknown feedback survey '{$slug}'.");
    }

    /** The URL slug of a survey code. */
    public static function slug(string $survey): string
    {
        return (string) array_search($survey, self::SLUGS, true);
    }

    /**
     * The work-list query of a survey, newest first; `$status` PENDING (no answered survey yet) / DONE / ALL, `$search`
     * by name, mobile or number.
     *
     * @return Builder<Enquiry>|Builder<TestDrive>|Builder<Booking>
     */
    public function query(string $survey, string $status = 'PENDING', string $search = ''): Builder
    {
        $answered = CrmFeedback::withoutDataScope()->answered()->where('survey', $survey)->select('subject_id');
        $search = trim($search);

        $query = match ($survey) {
            'ENQUIRY' => Enquiry::query()->where(fn ($q) => $q->whereNull('enquiry_type')->orWhere('enquiry_type', '!=', 'WALK_IN'))
                ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$search}%")->orWhere('mobile', 'like', "%{$search}%")
                    ->orWhere('enquiry_no', 'like', "%{$search}%")))
                ->orderByDesc('id'),
            'TEST_DRIVE' => TestDrive::query()
                ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('customer_name', 'like', "%{$search}%")->orWhere('customer_phone', 'like', "%{$search}%")
                    ->orWhere('test_drive_no', 'like', "%{$search}%")))
                ->orderByDesc('id'),
            'BOOKING_CANCELLATION' => Booking::query()->whereIn('status', ['3', '4', '5', '7'])->when($search !== '', fn ($q) => $this->searchBookings($q, $search))->orderByDesc('id'),
            'POST_DELIVERY' => Booking::query()->where('status', '2')->whereIn('id', BookingDelivery::withoutGlobalScopes()->where('status', 1)->select('bid'))
                ->when($search !== '', fn ($q) => $this->searchBookings($q, $search))->orderByDesc('id'),
            default => throw new InvalidArgumentException("Unknown feedback survey '{$survey}'."),
        };

        return match ($status) {
            'DONE' => $query->whereIn($query->getModel()->getQualifiedKeyName(), $answered),
            'ALL' => $query,
            default => $query->whereNotIn($query->getModel()->getQualifiedKeyName(), $answered),
        };
    }

    /** One record of a survey's list (refuses a record outside the list or the user's scope). */
    public function find(string $survey, int $id): Model
    {
        return $this->query($survey, 'ALL')->whereKey($id)->firstOrFail();
    }

    /**
     * What the list and the survey page show of a record.
     *
     * @return array{subject_type: string, ref: string, name: string, mobile: string, date: mixed, vehicle: string, stage: string, branch_code: ?string, location_code: ?string}
     */
    public function describe(string $survey, Model $subject): array
    {
        if ($subject instanceof Enquiry) {
            return [
                'subject_type' => 'ENQUIRY',
                'ref' => (string) ($subject->enquiry_no ?: 'XENQ-'.$subject->id),
                'name' => (string) $subject->name,
                'mobile' => (string) $subject->mobile,
                'date' => $subject->enquiry_date,
                'vehicle' => trim($subject->getAttribute('model').' '.$subject->getAttribute('variant')),
                'stage' => (string) $subject->stage,
                'branch_code' => $subject->dealer_branch,
                'location_code' => $subject->dealer_location,
            ];
        }
        if ($subject instanceof TestDrive) {
            $enquiry = $subject->enquiry_no ? Enquiry::withoutDataScope()->where('enquiry_no', $subject->enquiry_no)->first() : null;

            return [
                'subject_type' => 'TEST_DRIVE',
                'ref' => (string) $subject->test_drive_no,
                'name' => (string) $subject->customer_name,
                'mobile' => (string) $subject->customer_phone,
                'date' => $subject->actual_td_end_time ?? $subject->actual_td_start_time ?? $subject->td_created_date,
                'vehicle' => trim($subject->model.' '.$subject->variant),
                'stage' => (string) $subject->stage,
                'branch_code' => $enquiry?->dealer_branch,
                'location_code' => $enquiry?->dealer_location,
            ];
        }
        if ($subject instanceof Booking) {
            $enquiry = $subject->enq_no ? Enquiry::resolveByAnyReference((string) $subject->enq_no) : null;

            return [
                'subject_type' => 'BOOKING',
                'ref' => 'Booking #'.$subject->id.($subject->dms_otf ? ' · OTF '.$subject->dms_otf : ''),
                'name' => (string) ($enquiry->name ?? ''),
                'mobile' => (string) ($enquiry->mobile ?? ''),
                'date' => $survey === 'POST_DELIVERY' ? ($subject->del_date ?? $subject->inv_date) : ($subject->cancel_date ?? $subject->booking_date),
                'vehicle' => trim(($enquiry?->getAttribute('model') ?? $subject->model_code ?? '').' '.($enquiry?->getAttribute('variant') ?? '')),
                'stage' => (class_exists(BookingStatusService::class) ? BookingStatusService::NAMES[(int) $subject->status] ?? null : null) ?? (string) $subject->status,   // DEC-355: no booking module in the WABA edition
                'branch_code' => $subject->branch_code,
                'location_code' => $subject->location_code,
            ];
        }

        throw new InvalidArgumentException('Not a feedback subject.');
    }

    /**
     * Bookings whose number / OTF matches, or whose enquiry's customer name / mobile does.
     *
     * @param  Builder<Booking>  $query
     * @return Builder<Booking>
     */
    private function searchBookings(Builder $query, string $search): Builder
    {
        $enquiries = Enquiry::withoutDataScope()->where(fn ($w) => $w->where('name', 'like', "%{$search}%")->orWhere('mobile', 'like', "%{$search}%"))
            ->limit(500)->get(['id', 'enquiry_no']);
        $refs = $enquiries->flatMap(fn (Enquiry $e) => array_filter([(string) $e->id, 'XENQ-'.$e->id, (string) $e->enquiry_no]))->values()->all();

        return $query->where(fn ($w) => $w->where('id', ctype_digit($search) ? (int) $search : 0)->orWhere('dms_otf', 'like', "%{$search}%")
            ->when($refs !== [], fn ($x) => $x->orWhereIn('enq_no', $refs)));
    }
}
