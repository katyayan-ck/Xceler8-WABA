<?php

namespace App\Models\Module\Booking;

use App\Models\Admin\Branch;
use App\Models\Admin\Location;
use App\Models\BaseModel;
use App\Models\Module\Finance\BookingFinance;
use App\Models\Traits\HasCommunications;
use App\Models\Traits\HasDataScope;
use App\Models\Traits\HasDocuments;
use App\Models\Vehicle\Segment;
use App\Services\IAM\DataScope\ScopeCodeFiller;
use App\Support\Privacy\EncryptedIdentifier;
use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * Columns (live schema, declared for static analysis — DEC-131):
 *
 * @property mixed $id
 * @property mixed $enq_no
 * @property mixed $quotation_id
 * @property mixed $b_type
 * @property mixed $b_cat
 * @property mixed $b_mode
 * @property mixed $col_type
 * @property mixed $col_by
 * @property mixed $sap_no
 * @property mixed $dms_no
 * @property mixed $b_source
 * @property mixed $dsa_id
 * @property mixed $online_bk_ref_no
 * @property mixed $booking_date
 * @property mixed $receipt_no
 * @property mixed $receipt_date
 * @property mixed $booking_amount
 * @property mixed $payment_mode
 * @property mixed $pan_no
 * @property mixed $adhar_no
 * @property mixed $gstn
 * @property mixed $dms_otf
 * @property mixed $order
 * @property mixed $otf_date
 * @property mixed $dms_so
 * @property mixed $cpd
 * @property mixed $mapped
 * @property mixed $chassis_no
 * @property mixed $del_type
 * @property mixed $del_date
 * @property mixed $inv_no
 * @property mixed $inv_date
 * @property mixed $votf_status
 * @property mixed $dealer_inv_no
 * @property mixed $dealer_inv_date
 * @property mixed $cancel_date
 * @property mixed $refund_request_date
 * @property mixed $refund_date
 * @property mixed $refund_rejection_date
 * @property mixed $dealer_status
 * @property mixed $pending
 * @property mixed $pending_remark
 * @property mixed $retail
 * @property mixed $payout
 * @property mixed $status
 * @property mixed $created_at
 * @property mixed $created_by
 * @property mixed $updated_at
 * @property mixed $updated_by
 * @property mixed $deleted_at
 * @property mixed $deleted_by
 * @property mixed $sale_type
 * @property mixed $body_type
 * @property mixed $final_data
 * @property mixed $votf_no
 * @property mixed $consultant
 * @property mixed $buyer_type
 * @property mixed $accessories
 * @property mixed $segment_code
 * @property mixed $variant_code
 * @property mixed $model_code
 * @property mixed $sub_segment_code
 * @property mixed $location_code
 * @property mixed $branch_code
 * @property mixed $remarks
 *
 * Display-only attributes (not columns, never saved): copied from the enquiry / exchange / joined rows by the booking services for the edit forms, grids and PDFs:
 * @property mixed $alt_mobile
 * @property mixed $c_dob
 * @property mixed $care_of
 * @property mixed $care_of_type
 * @property mixed $city
 * @property mixed $color_code
 * @property mixed $details
 * @property mixed $district
 * @property mixed $exchange_bonus
 * @property mixed $exist_oem
 * @property mixed $exist_oem1
 * @property mixed $exist_oem2
 * @property mixed $expected_price
 * @property mixed $fin_mode
 * @property mixed $financier
 * @property mixed $gender
 * @property mixed $loan_status
 * @property mixed $location_other
 * @property mixed $make_year
 * @property mixed $mobile
 * @property mixed $name
 * @property mixed $occ
 * @property mixed $odo_reading
 * @property mixed $offered_price
 * @property mixed $pincode
 * @property mixed $r_mobile
 * @property mixed $r_name
 * @property mixed $registration_no
 * @property mixed $segment_name
 * @property mixed $tehsil
 * @property mixed $territory
 * @property mixed $vehicle_oem_code
 * @property mixed $vh1_detail
 * @property mixed $vh2_detail
 * @property mixed $vpo
 */
class Booking extends BaseModel implements HasMedia
{
    /**
     * DEC-216 / D-10: the customer's Aadhaar and PAN are encrypted at rest (no look-ups by them on bookings).
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'adhar_no' => EncryptedIdentifier::class.':aadhaar',
            'pan_no' => EncryptedIdentifier::class.':pan',
        ]);
    }

    // DEC-071: filtered by the signed-in user's data scope (config/data_scope.php)
    use CrudTrait;
    use HasCommunications;
    use HasDataScope;

    /** Fill empty branch / location / vehicle codes before every save so data scoping can filter the row (DEC-071). */
    protected static function booted(): void
    {
        parent::booted();

        static::saving(fn (self $record) => app(ScopeCodeFiller::class)->fillBooking($record));
    }

    use HasDocuments;
    use InteractsWithMedia;
    use SoftDeletes;

    // protected Carpdates = ['booking_date'];
    protected $table = 'xlr8_booking_master';

    /** DEC-168: `col_type` values (the one list for the form, history and screens). */
    public const COLLECTION_TYPES = [
        1 => 'Receipt',
        2 => 'Field Collection By Sales Team',
        3 => 'Field Collection By DSA',
        4 => 'Used Car Purchase',
        5 => 'Nil Payment',
    ];

    /** DEC-168: a booking taken without any payment — amount 0. */
    public const COLLECTION_NIL_PAYMENT = 5;

    /** DEC-168: the field-collection types, the only ones whose booking amount the user types. */
    public const COLLECTION_FIELD = [2, 3];

    /**
     * DEC-171: the types a user may pick on Add Booking (Field Collection by Sales Team / DSA, Nil Payment). Receipt (1)
     * and Used Car Purchase (4) are set only from a receipt / voucher already made for the enquiry.
     */
    public const COLLECTION_CHOOSABLE = [2, 3, 5];

    protected $fillable = [];

    protected $guarded = ['id'];

    /** belongsTo Segment (`segment_code → code`). */
    public function segment()
    {
        return $this->belongsTo(Segment::class, 'segment_code', 'code');
    }

    /**
     * Relationships
     */
    public function bookingAmounts()
    {
        return $this->hasMany(BookingAmount::class, 'bid', 'id');
    }

    /** belongsTo Location (`location_code → code`). */
    public function location()
    {
        return $this->belongsTo(Location::class, 'location_code', 'code');
        // or 'code' depending on your foreign key logic
    }

    /** belongsTo Branch (`branch_code → code`). */
    public function branch()
    {
        return $this->belongsTo(Branch::class, 'branch_code', 'code');
        // or 'code' depending on your foreign key logic
    }

    /** hasMany BookingFinance (`bid → id`). */
    public function finances()
    {
        return $this->hasMany(BookingFinance::class, 'bid', 'id');   // satellite tables key on `bid` (BUG-193)
    }

    /** hasMany BookingExchange (`bid → id`). */
    public function exchanges()
    {
        return $this->hasMany(BookingExchange::class, 'bid', 'id');
    }

    /**
     * Sum of all (non-soft-deleted) BookingAmount rows for this booking.
     * Already existed but was never called anywhere in the app - now the
     * SSOT for a calculation that was independently duplicated inline via
     * BookingAmount::where('bid', ...)->sum('amount') at 6 call sites in
     * BookingCrudController - see docs/changelog.md (2026-09-22).
     */
    public function totalReceivedAmount(): float
    {
        return (float) ($this->bookingAmounts()->sum('amount') ?? 0);
    }

    /**
     * Scopes for Booking Conditions
     */
    /**
     * DEC-171 (owner 16-10): the one "Pending DMS data" list — a live / pending actual booking still missing any DMS or
     * KYC value: DMS (Salesforce) number, DMS OTF number, OTF date, PAN or Aadhaar (the old Pending KYC list folded in;
     * all of them are on the DMS edit form). `$table` = the alias the query uses for the booking table ('' = none).
     */
    public function scopeMissingDmsData($query, string $table = '')
    {
        $c = fn (string $column) => $table === '' ? $column : $table.'.'.$column;

        return $query->whereIn($c('status'), [1, 8])->where($c('b_type'), 'Active')
            ->where(function ($q) use ($c) {
                foreach (['dms_no', 'dms_otf', 'pan_no', 'adhar_no'] as $column) {
                    $q->orWhereNull($c($column))->orWhere($c($column), '');
                }
                $q->orWhereNull($c('otf_date'))->orWhere($c('otf_date'), '0000-00-00');
            });
    }

    /** Scope "live, any type": `whereIn('status', [1, 8])` — like `live()` but without the `b_type = Active` filter. */
    public function scopeLiveAll($query)
    {
        return $query->whereIn('status', [1, 8]);
    }

    /** Scope "live": `whereIn('status', [1, 8])->where('b_type', 'Active')`. */
    public function scopeLive($query)
    {
        return $query->whereIn('status', [1, 8])->where('b_type', 'Active');
    }

    /** Scope "pending data all": `where('status', 8)`. */
    public function scopePendingDataAll($query)
    {
        return $query->where('status', 8);
    }

    /** Scope "pending data": `where('status', 8)->where('b_type', 'Active')`. */
    public function scopePendingData($query)
    {
        return $query->where('status', 8)->where('b_type', 'Active');
    }

    /** Scope "active booking": `where('b_type', 'Active')->whereIn('status', [1, 8])`. */
    public function scopeActiveBooking($query)
    {
        return $query->where('b_type', 'Active')->whereIn('status', [1, 8]);
    }

    /** Scope "dummy booking": `where('b_type', 'Dummy')->whereIn('status', [1, 8])`. */
    public function scopeDummyBooking($query)
    {
        return $query->where('b_type', 'Dummy')->whereIn('status', [1, 8]);
    }

    /** Scope "on hold": `where('status', 6)`. */
    public function scopeOnHold($query)
    {
        return $query->where('status', 6);
    }

    /** Scope "invoiced": `where('status', 2)`. */
    public function scopeInvoiced($query)
    {
        return $query->where('status', 2);
    }

    /** Scope "pending invoice": `where('status', 2)->where('dealer_status', 1)`. */
    public function scopePendingInvoice($query)
    {
        return $query->where('status', 2)->where('dealer_status', 1);
    }

    /** Scope "cancelled": `where('status', 3)`. */
    public function scopeCancelled($query)
    {
        return $query->where('status', 3);
    }

    /** Scope "refund queued": `where('status', 4)`. */
    public function scopeRefundQueued($query)
    {
        return $query->where('status', 4);
    }

    /** Scope "refunded": `where('status', 5)`. */
    public function scopeRefunded($query)
    {
        return $query->where('status', 5);
    }

    /** Scope "refund rejected": `where('status', 7)`. */
    public function scopeRefundRejected($query)
    {
        return $query->where('status', 7);
    }

    /** Scope "request order": `where('order', 1)`. */
    public function scopeRequestOrder($query)
    {
        return $query->where('order', 1);
    }

    /** Scope "verified order": `where('order', 2)`. */
    public function scopeVerifiedOrder($query)
    {
        return $query->where('order', 2);
    }

    /** Scope "ordered": `where('order', 3)`. */
    public function scopeOrdered($query)
    {
        return $query->where('order', 3);
    }

    /** Scope "hot enquiries": `where('b_type', 'Active')->whereIn('status', [1, 8])`. */
    public function scopeHotEnquiries($query)
    {
        return $query->where('b_type', 'Active')->whereIn('status', [1, 8]);
    }

    /** Scope "older than": `whereRaw('DATEDIFF(CURDATE(), booking_date) > ?', [$days])`. */
    public function scopeOlderThan($query, $days)
    {
        return $query->whereRaw('DATEDIFF(CURDATE(), booking_date) > ?', [$days]);
    }

    /**
     * Scope for Pending KYC
     */
    public function scopePendingKYC($query)
    {
        return $query->whereIn('status', [1, 8])
            ->where(function ($query) {
                $query->where(function ($q) {
                    $q->whereNull('pan_no')->orWhere('pan_no', '');
                })->where(function ($q) {
                    $q->whereNull('adhar_no')->orWhere('adhar_no', '');
                })->where(function ($q) {
                    $q->whereNull('gstn')->orWhere('gstn', '');
                });
            });
    }

    /**
     * Scope for Pending DMS
     */
    public function scopePendingDMS($query)
    {
        $excludedOrderIds = self::whereIn('order', [1, 2, 3])
            ->pluck('id')
            ->toArray();

        return $query->whereIn('status', [1, 8])
            ->whereNotIn('id', $excludedOrderIds)
            ->where(function ($query) {
                $query->where(function ($q) {
                    $q->whereNull('dms_no')->orWhere('dms_no', '');
                })->orWhere(function ($q) {
                    $q->whereNull('dms_otf')->orWhere('dms_otf', '');
                })->orWhere(function ($q) {
                    $q->whereNull('otf_date')->orWhere('otf_date', '');
                });
            });
    }
}
