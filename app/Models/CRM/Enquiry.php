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
use App\Services\IAM\DataScope\ScopeCodeFiller;
use App\Support\Facades\DataScope;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Facades\Cache;

/**
 * A sales enquiry (`XENQ-{id}`): customer, vehicle interest, sources, follow-ups, assignment; data-scoped (DEC-071).
 */
class Enquiry extends BaseModel
{
    // DEC-071: filtered by the signed-in user's data scope (config/data_scope.php)

    // Timeline via the Chat utility (DEC-068). HasColumnTransformations stays off: it would change stored values.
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

    protected array $columnTransformations = [

        'enquiry_no' => 'uppercase|trim',

        'name' => 'trim|ucwords',
        'care_of' => 'trim|ucwords',

        'mobile' => 'trim',

        'email' => 'trim|lowercase',

        'reference_details' => 'trim',

        'referred_by' => 'trim',

        'referee_phone' => 'trim',

        'referee_name' => 'trim|ucwords',

        'company_name' => 'trim',

        'exchange_make' => 'trim',

        'exchange_model' => 'trim',

        'vehicle_no' => 'uppercase|trim',

        'remarks' => 'trim',

        'source_code' => 'uppercase|trim',

        'sub_source' => 'uppercase|trim',

        'segment_code' => 'uppercase|trim',

        'model_code' => 'uppercase|trim',

        'variant_code' => 'uppercase|trim',

        'color_code' => 'uppercase|trim',

    ];

    // ==================== ENQUIRY LIST vs ORIGIN-BASED LISTING ====================
    // Segment / Model / Variant each have two columns in the table
    // (e.g. `segment_code` and `segment`). Either one being filled
    // counts as that item being "answered".
    public const LONG_FORM_PAIRED_FIELDS = [
        'segment_code' => 'segment',   // Segment
        'model_code' => 'model',     // Model
        'variant_code' => 'variant',   // Variant
    ];

    // Remaining fields that must ALL be non-blank for an enquiry to
    // count as "fully filled" and therefore show up in the plain
    // "Enquiry List" dropdown item, regardless of its origin.
    public const LONG_FORM_SINGLE_FIELDS = [
        'name',
        'mobile',                // Phone Number
        'email',                 // Email ID
        'gender',                // Gender
        'enquiry_type',          // Enquiry Type
        'source_code',           // Enquiry Source
        'likely_purchase_date',  // Likely Purchase Date
        'fuel_type',             // Fuel Type
        'transmission',          // Transmission
        'drivetrain',            // Drivetrain
        'seating',               // Seating
        'color_code',            // Color
        'tehsil',                // Customer Tehsil
        'district',              // Customer District
        'city',                  // Customer City
        'sc_name',                // Sales Consultant
        'dealer_branch',          // Dealer Branch
        'dealer_location',        // Dealer Location
    ];

    /**
     * Enquiry List (the plain, origin-agnostic dropdown item):
     * - Segment/Model/Variant: code OR name column filled.
     * - Every other LONG_FORM_SINGLE_FIELDS column filled.
     * - is_active = 1.
     */
    public function scopeFormComplete($query)
    {
        foreach (self::LONG_FORM_PAIRED_FIELDS as $codeField => $nameField) {
            $query->where(function ($q) use ($codeField, $nameField) {
                $q->where(function ($q2) use ($codeField) {
                    $q2->whereNotNull($codeField)->where($codeField, '!=', '');
                })->orWhere(function ($q2) use ($nameField) {
                    $q2->whereNotNull($nameField)->where($nameField, '!=', '');
                });
            });
        }

        foreach (self::LONG_FORM_SINGLE_FIELDS as $field) {
            $query->whereNotNull($field)->where($field, '!=', '');
        }

        return $query->where('is_active', 1);
    }

    /**
     * Every other (origin-based) dropdown listing: only rows where
     * at least one of the above is still blank (i.e. for Segment/
     * Model/Variant, BOTH the code and the name column are blank).
     * Once a row satisfies formComplete(), it "graduates" out of
     * these listings and only shows up in the plain Enquiry List.
     */
    public function scopeFormIncomplete($query)
    {
        return $query->where(function ($q) {
            foreach (self::LONG_FORM_PAIRED_FIELDS as $codeField => $nameField) {
                $q->orWhere(function ($q2) use ($codeField, $nameField) {
                    $q2->where(function ($q3) use ($codeField) {
                        $q3->whereNull($codeField)->orWhere($codeField, '');
                    })->where(function ($q3) use ($nameField) {
                        $q3->whereNull($nameField)->orWhere($nameField, '');
                    });
                });
            }

            foreach (self::LONG_FORM_SINGLE_FIELDS as $field) {
                $q->orWhereNull($field)->orWhere($field, '');
            }
        });
    }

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
                    ->whereRaw("(xlr8_cre_enquiry_fup.x8_enq_no = CAST(xlr8_crm_enquiries.id AS CHAR) OR xlr8_cre_enquiry_fup.x8_enq_no = CONCAT('XENQ-', xlr8_crm_enquiries.id))")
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
        return $query->where('is_active', 1)
            ->where('current_origin', 'Xceler8');
    }

    public const STATUS_NEW = 'new';

    public const STATUS_IN_FOLLOWUP = 'in_followup';

    public const STATUS_QUOTATION_SENT = 'quotation_sent';

    public const STATUS_QUOTATION_APPROVED = 'quotation_approved';

    public const STATUS_BOOKING_DONE = 'booking_done';

    public const STATUS_OTF_GENERATED = 'otf_generated';

    public const STATUS_LOST = 'lost';

    public const STATUS_CANCELLED = 'cancelled';

    // ==================== CODE-BASED RELATIONSHIPS ====================
    /**
     * Resolves an Enquiry from a reference value that may be the numeric
     * primary key, the enquiry_no, or the quick_enquiry_no - Booking rows
     * store their linked enquiry (enq_no) in any of these three shapes
     * depending on how/when the Booking was created. SSOT for a lookup
     * previously duplicated inline 17 times in BookingCrudController (2026-09-22).
     */
    public static function resolveByAnyReference(mixed $reference): ?self
    {
        if ($reference === null || $reference === '') {
            return null;
        }

        return static::where('id', $reference)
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

    /** The enquiry's campaign. */
    public function campaign()
    {
        return $this->belongsTo(
            Campaign::class,
            'planned_campaign',
            'name'
        );
    }

    /** The vehicle model of interest (by code). */
    public function model()
    {
        return $this->belongsTo(
            VehicleModel::class,
            'model_code',
            'code'
        );
    }

    /** The segment of interest (by code). */
    public function segment()
    {
        return $this->belongsTo(
            Segment::class,
            'segment_code',
            'code'
        );
    }

    /** The variant of interest (by code). */
    public function variant()
    {
        return $this->belongsTo(Variant::class, 'variant_code', 'code');
    }

    /** The colour of interest (by code). */
    public function color()
    {
        return $this->belongsTo(Color::class, 'color_code', 'code');
    }

    // Scopes, accessors, and caching remain the same as previous version
    /** Enquiries not lost, cancelled or booked. */
    public function scopeOpen($query)
    {
        return $query->whereNotIn('quick_status', [self::STATUS_LOST, self::STATUS_CANCELLED, self::STATUS_BOOKING_DONE]);
    }

    /** Enquiries assigned to one consultant. */
    public function scopeForConsultant($query, int $userId)
    {
        return $query->where('sc_name', $userId);
    }

    /**
     * Scope a query to only include Hyperlocal enquiries
     */
    public function scopeHyperlocal($query)
    {
        return $query->where('source_code', 'HYPERLOCAL')
            ->orWhere('source_code', 'hyperlocal')
            ->orWhere('sub_source', 'Hyperlocal')
            ->orWhere('sub_source', 'hyperlocal');
    }

    /** Enquiries of one current origin (QUICK, LONG, REFERENCE, VIRTUAL, WHATSAPP). */
    public function scopeCurrentOrigin($query, string $origin)
    {
        return $query->where('current_origin', strtoupper($origin));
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

    /** How many open enquiries a consultant has (cached 5 minutes). */
    public static function getOpenCountByConsultant(int $userId): int
    {
        return Cache::remember("crm_enquiry_open_count_{$userId}", 300, function () use ($userId) {
            return self::open()->forConsultant($userId)->count();
        });
    }

    /** Forget a consultant's cached open-enquiry count. */
    public static function clearConsultantCache(int $userId): void
    {
        Cache::forget("crm_enquiry_open_count_{$userId}");
    }
}
