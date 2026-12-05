<?php

namespace App\Models\CRM;

use App\Models\Admin\Person;
use App\Models\BaseModel;
use App\Models\Traits\HasCommunications;
use App\Models\Traits\HasDataScope;
use App\Models\User;
use App\Models\Vehicle\Color;
use App\Models\Vehicle\Segment;
use App\Models\Vehicle\Variant;
use App\Models\Vehicle\VehicleModel;
use App\Services\EnquiryReferenceService;
use App\Services\IAM\DataScope\ScopeCodeFiller;
use App\Services\Sales\Enquiry\EnquiryService;
use App\Services\Sales\Enquiry\EnquiryTeamAccessService;
use App\Support\Facades\DataScope;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A sales enquiry (`XENQ-{id}`): customer, vehicle interest, sources, follow-ups, assignment; data-scoped (DEC-071).
 *
 * Columns (live schema, declared for static analysis — DEC-131):
 *
 * @property mixed $alt_mobile set on the booking form only (alias of `alternate_mobile`, not a column)
 * @property mixed $sc_code set on the booking form only (alias of `x8_sc_code`, not a column)
 * @property mixed $id
 * @property mixed $origin
 * @property mixed $current_origin
 * @property mixed $dms_enq_no
 * @property mixed $x8_enq_assign_date
 * @property mixed $enquiry_no
 * @property mixed $enquiry_date
 * @property mixed $enq_assign_date
 * @property mixed $quick_enquiry_no
 * @property mixed $quick_enquiry_date
 * @property mixed $quick_enq_assign_date
 * @property mixed $quick_status
 * @property mixed $enquiry_type
 * @property mixed $source_code
 * @property mixed $sub_source
 * @property mixed $likely_purchase_date
 * @property mixed $likely_purchase_days
 * @property mixed $cre_likely_purchase_date
 * @property mixed $cre_likely_purchase_days
 * @property string|null $x8_quotation_no DEC-171: the Xceler8 quotation (id) of this enquiry
 * @property mixed $x8_quotation_date DEC-171: when that quotation was raised
 * @property mixed $oem_booking_no
 * @property mixed $oem_booking_date
 * @property mixed $oem_otf_no
 * @property mixed $x8_booking_no
 * @property mixed $x8_booking_date
 * @property mixed $vh_code
 * @property mixed $segment
 * @property mixed $segment_code
 * @property mixed $model
 * @property mixed $model_code
 * @property mixed $variant
 * @property mixed $variant_code
 * @property mixed $color
 * @property mixed $color_code
 * @property mixed $usage_area
 * @property mixed $km_travelled_daily
 * @property mixed $application_type
 * @property mixed $application
 * @property mixed $has_ev
 * @property mixed $person_code
 * @property mixed $name
 * @property mixed $care_of_type
 * @property mixed $care_of
 * @property mixed $mobile
 * @property mixed $alternate_mobile
 * @property mixed $email
 * @property mixed $occupation_type
 * @property mixed $customer_type
 * @property mixed $occupation_sub_type
 * @property mixed $company_name
 * @property mixed $gender
 * @property mixed $dob
 * @property mixed $marital_status
 * @property mixed $marriage_date
 * @property mixed $age_group
 * @property mixed $customer_address
 * @property mixed $zipcode
 * @property mixed $vpo
 * @property mixed $tehsil
 * @property mixed $district
 * @property mixed $city
 * @property mixed $territory
 * @property mixed $purchase_type
 * @property mixed $purchase_type_crm
 * @property mixed $interested_in_exchange
 * @property mixed $brand_make
 * @property mixed $brand_model
 * @property mixed $vehicle_no
 * @property mixed $make_year
 * @property mixed $odo_reading
 * @property mixed $expected_price
 * @property mixed $offered_price
 * @property mixed $exchange_bonus
 * @property mixed $fin_mode
 * @property mixed $financier
 * @property mixed $x8_sc_code
 * @property mixed $x8_sc_mile_id
 * @property mixed $sc_name
 * @property mixed $sc_mile_id
 * @property mixed $consid_brand
 * @property mixed $consid_model
 * @property mixed $consid_variant
 * @property mixed $consid_brand2
 * @property mixed $consid_model2
 * @property mixed $consid_variant2
 * @property mixed $fup_count
 * @property mixed $followup_type
 * @property mixed $followup_remarks_type
 * @property mixed $first_planned_followup_date
 * @property mixed $first_actual_followup_date
 * @property mixed $recent_planned_followup_date
 * @property mixed $recent_actual_followup_date
 * @property mixed $next_planned_followup_date
 * @property mixed $first_fup_remarks
 * @property mixed $remarks
 * @property mixed $stage
 * @property mixed $enq_stage_mismatch
 * @property mixed $next_fup_mismatch
 * @property mixed $latest_fup_remarks_mismatch
 * @property mixed $test_drive_mismatch
 * @property mixed $td_count
 * @property mixed $test_drive_no
 * @property mixed $td_date
 * @property mixed $lost_reason
 * @property mixed $lost_sub_reason
 * @property mixed $lost_detail_reason
 * @property mixed $lost_remarks
 * @property mixed $cre_lost_reason
 * @property mixed $cre_lost_sub_reason
 * @property mixed $cre_fup_count
 * @property mixed $virtual_no
 * @property mixed $call_status
 * @property mixed $call_duration
 * @property mixed $virtual_call_date
 * @property mixed $call_nature
 * @property mixed $lead_id
 * @property mixed $lead_datetime
 * @property mixed $call_url
 * @property mixed $call_type
 * @property mixed $lead_status
 * @property mixed $dealer_code
 * @property mixed $client_crm_status
 * @property mixed $wapp_campaign_name
 * @property mixed $wapp_campaign_date
 * @property mixed $reference_details
 * @property mixed $referred_by
 * @property mixed $referee_phone
 * @property mixed $referee_name
 * @property mixed $referee_model
 * @property mixed $referee_variant
 * @property mixed $referee_chassis
 * @property mixed $planned_campaign
 * @property mixed $dealer_branch
 * @property mixed $dealer_location
 * @property mixed $delayed
 * @property mixed $wrong_assign
 * @property mixed $booking_no
 * @property mixed $otf_no
 * @property mixed $duplicate
 * @property mixed $is_active
 * @property mixed $created_by
 * @property mixed $updated_by
 * @property mixed $deleted_by
 * @property mixed $created_at
 * @property mixed $updated_at
 * @property mixed $deleted_at
 * @property ?string $assigned_cre_code DEC-125 / DEC-135: the assigned CRE (employee code)
 * @property mixed $assigned_cre_at
 * @property ?string $assigned_crm_code DEC-125 / DEC-135: the assigned CRM (employee code)
 * @property mixed $assigned_crm_at
 * @property ?string $wapp_campaign_segment DEC-128 / DEC-135
 * @property ?string $wapp_campaign_model DEC-128 / DEC-135
 */
class Enquiry extends BaseModel
{
    // DEC-071: filtered by the signed-in user's data scope (config/data_scope.php)

    // Timeline via the Chat utility (DEC-068). Formats are applied by EnquiryService on every save (DEC-180), not by a model trait.
    use HasCommunications;
    use HasDataScope;

    /** Fill empty branch / location / vehicle codes before every save so data scoping can filter the row (DEC-071). */
    protected static function booted(): void
    {
        parent::booted();

        static::saving(fn (self $record) => app(ScopeCodeFiller::class)->fillEnquiry($record, DataScope::user()));
    }

    protected $table = 'xlr8_crm_enquiries';

    // This tells Laravel: "Do not guard any columns, let me mass-assign everything."
    protected $guarded = [];

    // protected $fillable = [

    //     'origin',
    //     'current_origin',
    //     'cne',

    //     'enquiry_no',
    //     'enquiry_type',
    //     'source_code',
    //     'sub_source',

    //     'person_code',

    //     'reference_details',
    //     'referred_by',
    //     'referee_phone',
    //     'referee_name',

    //     'planned_campaign',

    //     'likely_purchase_date',

    //     'activity_type',
    //     'activity_segment',
    //     'activity_model',
    //     'activity_start_date',
    //     'activity_end_date',
    //     'activity_branch',
    //     'activity_location',

    //     'first_name',
    //     'last_name',
    //     'mobile',
    //     'email',

    //     'occupation_type',
    //     'occupation_sub_type',

    //     'customer_type',

    //     'company_name',

    //     'gender',

    //     'dob',

    //     'marital_status',
    //     'marriage_date',

    //     'age_group',

    //     'zipcode',
    //     'tehsil',
    //     'district',
    //     'city',

    //     'has_ev',

    //     'purchase_type',

    //     'exchange_make',
    //     'exchange_model',
    //     'vehicle_no',

    //     'remarks',

    //     'segment_code',
    //     'model_code',
    //     'variant_code',
    //     'color_code',

    //     'fuel_type',
    //     'transmission',
    //     'drivetrain',
    //     'seating',

    //     'usage_area',
    //     'km_travelled_daily',

    //     'application_type',
    //     'application',

    //     'place_of_registration',

    //     'dealer_branch',
    //     'dealer_location',

    //     'sc_name',

    //     'consider_make',
    //     'consider_model',
    //     'consider_variant',

    //     'followup_type',
    //     'followup_date',
    //     'followup_time',

    //     'manufacturing_year',
    //     'odometer_reading',
    //     'expected_price',
    //     'offered_price',
    //     'exchange_bonus',
    //     'difference',
    //     'finance_mode',
    //     'financier',

    //     'created_by',
    //     'updated_by',
    //     'deleted_by',

    // ];

    // Redirect exchange_make to brand_make
    protected function exchangeMake(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->brand_make,
            set: fn ($value) => ['brand_make' => $value],
        );
    }

    // Redirect exchange_model to brand_model
    protected function exchangeModel(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->brand_model,
            set: fn ($value) => ['brand_model' => $value],
        );
    }

    // Redirect consider_make to consid_brand
    protected function considerMake(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->consid_brand,
            set: fn ($value) => ['consid_brand' => $value],
        );
    }

    // Redirect consider_model to consid_model
    protected function considerModel(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->consid_model,
            set: fn ($value) => ['consid_model' => $value],
        );
    }

    // Redirect consider_variant to consid_variant
    protected function considerVariant(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->consid_variant,
            set: fn ($value) => ['consid_variant' => $value],
        );
    }

    protected $casts = [

        // 'likely_purchase_date' => 'date',

        'activity_start_date' => 'date',

        'activity_end_date' => 'date',

        'dob' => 'date',

        'marriage_date' => 'date',

        'followup_date' => 'date',

    ];

    /** Add the enquiry's date / flag casts to the inherited ones. */
    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->casts = array_merge($this->casts, [
            'enquiry_date' => 'date',
            'expected_delivery_date' => 'date',
            'has_rsa' => 'boolean',
            'has_extended_warranty' => 'boolean',
            'status' => 'integer',
        ]);
    }

    /** Writes and field formats: EnquiryService (DEC-180); the transform backstop of other writers reads it too. */
    protected string $entityService = EnquiryService::class;

    /** Active enquiries that have every field the main list requires. */
    public function scopeMainListing($query)
    {
        return $query->where('is_active', 1)->where(function ($q) {

            // 1. Mandatory Fields globally applied to ALL enquiries (OEM & CNE)
            $requiredFields = [
                'likely_purchase_days',
                'segment_code',
                'model_code',
                'variant_code',
                'color_code',
                'name',
                'mobile',
                'gender',
                'zipcode',
                'tehsil',
                'district',
                'city',
                'purchase_type',
                'purchase_type_crm',
                'cre_likely_purchase_days',
            ];

            foreach ($requiredFields as $field) {
                $q->whereNotNull($field)->where($field, '!=', '');
            }

            // 2. x8_enq_assign_date with quick_enq_assign_date or enq_assign_date
            $q->where(function ($sub) {
                $sub->whereNotNull('x8_enq_assign_date')
                    ->orWhereNotNull('quick_enq_assign_date')
                    ->orWhereNotNull('enq_assign_date');
            });

            // 3. sc_name or sc_mile_id
            $q->where(function ($sub) {
                $sub->where(function ($sub1) {
                    $sub1->whereNotNull('sc_name')->where('sc_name', '!=', '');
                })->orWhere(function ($sub2) {
                    $sub2->whereNotNull('sc_mile_id')->where('sc_mile_id', '!=', '');
                });
            });

            // 4. x8_sc_mile_id or x8_sc_code
            $q->where(function ($sub) {
                $sub->where(function ($sub1) {
                    $sub1->whereNotNull('x8_sc_mile_id')->where('x8_sc_mile_id', '!=', '');
                })->orWhere(function ($sub2) {
                    $sub2->whereNotNull('x8_sc_code')->where('x8_sc_code', '!=', '');
                });
            });

            // 5. CRE FUP checks
            $q->whereExists(function ($subquery) {
                $subquery->selectRaw('1')   // BT-007 (DEC-093)
                    ->from('xlr8_cre_enquiry_fup')
                    ->whereColumn('xlr8_cre_enquiry_fup.enquiry_id', 'xlr8_crm_enquiries.id')   // indexed (BT-111)
                    ->whereNotNull('cre_enq_stage')->where('cre_enq_stage', '!=', '')
                    ->whereNotNull('cre_customer_stage')->where('cre_customer_stage', '!=', '')
                    ->whereNotNull('cre_fup_remarks')->where('cre_fup_remarks', '!=', '')
                    ->whereNotNull('cre_next_fup_date');
            });

            // 6. Ensure it either has an OEM Enquiry number OR it is an Xceler8 origin enquiry
            $q->whereNotNull('id')->where(function ($sub) {
                $sub->where(function ($oem) {
                    $oem->whereNotNull('enquiry_no')->where('enquiry_no', '!=', '')
                        ->orWhereNotNull('quick_enquiry_no')->where('quick_enquiry_no', '!=', '');
                })->orWhere('current_origin', 'Xceler8')
                    ->orWhere('current_origin', 'XCELER8');
            });
        });
    }

    /**
     * Scope for Xceler8 Enquiries created manually via CRM
     */
    public function scopeXceler8($query)
    {
        // DEC-171: by origin or current origin — an Xceler8 enquiry matched to the DMS dump stays in this list too
        return $query->where('is_active', 1)
            ->where(fn ($q) => $q->where('origin', 'Xceler8')->orWhere('current_origin', 'Xceler8'));
    }

    // ==================== CODE-BASED RELATIONSHIPS ====================
    /**
     * Resolves an Enquiry from a reference value that may be the numeric
     * primary key, the enquiry_no, or the quick_enquiry_no - Booking rows
     * store their linked enquiry (enq_no) in any of these three shapes
     * depending on how/when the Booking was created. SSOT for a lookup
     * previously duplicated inline 17 times in BookingCrudController - see
     * docs/changelog.md (2026-09-22). BUG-269: the project's own `XENQ-<id>` reference (EnquiryReferenceService) resolves
     * to that id too — bookings store it, and before this fix such a booking never found its enquiry.
     */
    public static function resolveByAnyReference(mixed $reference): ?self
    {
        if ($reference === null || $reference === '') {
            return null;
        }
        $id = app(EnquiryReferenceService::class)->fromReference(is_scalar($reference) ? (string) $reference : null);

        return static::where('id', $id ?? $reference)
            ->orWhere('enquiry_no', $reference)
            ->orWhere('quick_enquiry_no', $reference)
            ->first();
    }

    /** The lead the enquiry came from (by `lead_no`). */
    public function lead()
    {
        return $this->belongsTo(Lead::class, 'lead_no', 'lead_no');
    }

    /** The customer person (by `person_code`). */
    public function person()
    {
        return $this->belongsTo(Person::class, 'person_code', 'person_code');
    }

    /** The assigned sales consultant (user id in `sc_name`). */
    public function salesConsultant()
    {
        return $this->belongsTo(User::class, 'sc_name');
    }

    /**
     * The enquiry's campaign.
     *
     * @return BelongsTo<Campaign, $this>
     */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(
            Campaign::class,
            'planned_campaign',
            'name'
        );
    }

    /**
     * The vehicle model of interest (by code).
     *
     * @return BelongsTo<VehicleModel, $this>
     */
    public function model(): BelongsTo
    {
        return $this->belongsTo(
            VehicleModel::class,
            'model_code',
            'code'
        );
    }

    /**
     * The segment of interest (by code).
     *
     * @return BelongsTo<Segment, $this>
     */
    public function segment(): BelongsTo
    {
        return $this->belongsTo(
            Segment::class,
            'segment_code',
            'code'
        );
    }

    /**
     * The variant of interest (by code).
     *
     * @return BelongsTo<Variant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(Variant::class, 'variant_code', 'code');
    }

    /**
     * The colour of interest (by code).
     *
     * @return BelongsTo<Color, $this>
     */
    public function color(): BelongsTo
    {
        return $this->belongsTo(Color::class, 'color_code', 'code');
    }

    /** The enquiry's quotations (they store the enquiry id in `enquiry_no`, BUG-192). */
    public function quotations()
    {
        // Quotations store the enquiry id in `enquiry_no` (see Quotation::enquiry()) — BUG-192
        return $this->hasMany(Quotation::class, 'enquiry_no', 'id');
    }

    /**
     * Hyperlocal enquiries: source or sub-source Hyperlocal (any case — the columns compare case-insensitively).
     * DEC-207 / BT-110: the conditions are grouped, so a caller's other filters (`is_active = 1`) apply to all of them.
     */
    public function scopeHyperlocal($query)
    {
        return $query->where(fn ($q) => $q->where('source_code', 'HYPERLOCAL')->orWhere('sub_source', 'HYPERLOCAL'));
    }

    /**
     * DEC-171 (owner 16-10): "Pending in DMS" — active enquiries made in Xceler8 that the DMS has not given a number yet
     * (no DMS enquiry number and no quick enquiry number from the dump); a booking made from one shows on the row.
     */
    public function scopePendingInDms($query)
    {
        return $query->where('is_active', 1)
            ->where(fn ($q) => $q->whereNull('enquiry_no')->orWhere('enquiry_no', ''))
            ->where(fn ($q) => $q->whereNull('quick_enquiry_no')->orWhere('quick_enquiry_no', ''));
    }

    /**
     * Enquiries of one origin list (QUICK, LONG, REFERENCE, VIRTUAL, WHATSAPP). DEC-171 (owner 16-10): an enquiry belongs
     * to the list of its first `origin` **and** of its `current_origin` (Quick → Long shows in both, Reference → Long too).
     */
    public function scopeCurrentOrigin($query, string $origin)
    {
        $origin = strtoupper($origin);

        return $query->where(fn ($q) => $q->where('origin', $origin)->orWhere('current_origin', $origin));
    }

    /** Active quick enquiries. */
    public function scopeQuick($query)
    {
        return $query->currentOrigin('QUICK')->active();
    }

    /** Active long-form enquiries. */
    public function scopeLong($query)
    {
        return $query->currentOrigin('LONG')->active();
    }

    /** Active reference enquiries. */
    public function scopeReference($query)
    {
        return $query->currentOrigin('REFERENCE')->active();
    }

    /** Active virtual-number enquiries. */
    public function scopeVirtual($query)
    {
        return $query->currentOrigin('VIRTUAL')->active();
    }

    /** Active WhatsApp enquiries. */
    public function scopeWhatsapp($query)
    {
        return $query->currentOrigin('WHATSAPP')->active();
    }

    // ==================== ASSIGNED / UNASSIGNED SCOPES ====================
    // Assigned  = sc_name OR sc_mile_id has a value
    // Unassigned = both sc_name AND sc_mile_id are blank

    /** Enquiries with a consultant (`sc_name` or `sc_mile_id` set). */
    public function scopeAssigned($query)
    {
        return $query->where(function ($q) {
            $q->where(function ($q2) {
                $q2->whereNotNull('sc_name')->where('sc_name', '!=', '');
            })->orWhere(function ($q2) {
                $q2->whereNotNull('sc_mile_id')->where('sc_mile_id', '!=', '');
            });
        });
    }

    /** Enquiries without a consultant. */
    public function scopeUnassigned($query)
    {
        return $query->where(function ($q) {
            $q->where(function ($q2) {
                $q2->whereNull('sc_name')->orWhere('sc_name', '');
            })->where(function ($q2) {
                $q2->whereNull('sc_mile_id')->orWhere('sc_mile_id', '');
            });
        });
    }

    // ==================== PER-BLADE COMBINED SCOPES ====================
    // These map 1:1 to the dropdown pages so controllers just call these.

    /** Assigned quick enquiries. */
    public function scopeAssignedQuick($query)
    {
        return $query->quick()->assigned();
    }

    /** Unassigned quick enquiries. */
    public function scopeUnassignedQuick($query)
    {
        return $query->quick()->unassigned();
    }

    /** Assigned long-form enquiries. */
    public function scopeAssignedLong($query)
    {
        return $query->long()->assigned();
    }

    /** Unassigned long-form enquiries. */
    public function scopeUnassignedLong($query)
    {
        return $query->long()->unassigned();
    }

    /** The customer name, trimmed. */
    public function getFullNameAttribute(): string
    {
        return trim($this->name ?? '');
    }

    /**
     * Where the enquiry first came from (`origin`, never `current_origin` — a DMS Quick enquiry later moved to Long
     * still shows Quick; testers 15-10, BUG-285), e.g. "Dms Quick Enquiry".
     */
    public function getOriginLabelAttribute(): string
    {
        return match (strtoupper(trim((string) ($this->origin ?: $this->current_origin)))) {
            'LONG' => 'Dms Long Enquiry',
            'QUICK' => 'Dms Quick Enquiry',
            'VIRTUAL' => 'Virtual Number Enquiry',
            'HYPERLOCAL' => 'Hyperlocal Enquiry',
            'REFERENCE' => 'Reference Enquiry',
            'WHATSAPP' => 'WhatsApp Enquiry',
            default => 'Xceler8 Enquiry',
        };
    }

    /**
     * DEC-317: who may read the enquiry's timeline / team chat and documents: `sls.enqr.vw` (or `utl.chat.moderate`)
     * holders who pass the team rule — an owner (SC / CRE / CRM), anyone above an owner, the creator; unowned = all.
     */
    public function chatCanView(int $userId): bool
    {
        $user = User::query()->find($userId);

        return $user !== null && ($user->can('sls.enqr.vw') || $user->can('utl.chat.moderate'))
            && app(EnquiryTeamAccessService::class)->canSee($user, $this);
    }
}
