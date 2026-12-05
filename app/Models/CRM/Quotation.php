<?php

namespace App\Models\CRM;

use App\Models\Admin\Person;
use App\Models\BaseModel;
use App\Models\Traits\HasColumnTransformations;
use App\Models\Traits\HasCommunications;
use App\Models\Traits\HasDataScope;
use App\Models\User;
use App\Models\Vehicle\Color;
use App\Models\Vehicle\Variant;
use App\Models\Vehicle\VehicleModel;
use App\Services\Sales\Quotation\QuotationService;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A quotation for an enquiry (vehicle, pricing in `standard_data`, actions); data-scoped (DEC-071).
 *
 * Columns (live schema, declared for static analysis — DEC-131):
 *
 * @property mixed $id
 * @property mixed $enquiry_no
 * @property mixed $booking_no
 * @property mixed $revision
 * @property mixed $standard_data
 * @property mixed $onroad_price
 * @property mixed $invoice_price
 * @property mixed $status
 * @property mixed $created_by
 * @property mixed $updated_by
 * @property mixed $deleted_by
 * @property mixed $created_at
 * @property mixed $updated_at
 * @property mixed $deleted_at
 */
class Quotation extends BaseModel
{
    // DEC-071: filtered by the signed-in user's data scope (config/data_scope.php)
    use HasColumnTransformations, HasCommunications;
    use HasDataScope;

    protected $table = 'xlr8_crm_quotations';

    protected $fillable = [
        'quotation_no',
        'enquiry_no',
        'booking_id',
        'person_code',
        'segment_code',
        'model_code',
        'variant_code',
        'color_code',
        'sc_code',
        'assigned_to',
        'revision',
        'standard_data',
        // 'requested_data',
        // 'proposed_data',
        'final_data',
        'onroad_price',
        'invoice_price',
        'status',
        'fsc_last_remark',
        'approver_last_remark',
    ];

    protected $casts = [
        'standard_data' => 'array',
    ];

    /** Add the quotation's casts to the inherited ones. */
    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->casts = array_merge($this->casts, [
            'standard_data' => 'array',
            // 'requested_data' => 'array',
            // 'proposed_data'  => 'array',
            'onroad_price' => 'decimal:2',
            'invoice_price' => 'decimal:2',
            'revision' => 'integer',
        ]);
    }

    /** Writes and formats: QuotationService (DEC-177). */
    protected string $entityService = QuotationService::class;

    public const STATUS_RAISED = 'raised';

    /** Converted into a booking (BookingCoreService); an edit keeps it (BUG-096). */
    public const STATUS_BOOKED = 'booked';

    public const STATUS_PENDING_APPROVAL = 'pending_approval';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_REVISED = 'revised';

    public const STATUS_CLOSED = 'closed';

    // ==================== CODE-BASED RELATIONSHIPS ====================
    /**
     * The quotation's enquiry (the id is stored in `enquiry_no`, BUG-192).
     *
     * @return BelongsTo<Enquiry, $this>
     */
    public function enquiry(): BelongsTo
    {
        return $this->belongsTo(Enquiry::class, 'enquiry_no', 'id');
    }

    /** The customer person (by `person_code`). */
    public function person()
    {
        return $this->belongsTo(Person::class, 'person_code', 'person_code');
    }

    /** The sales consultant (user id in `sc_code`). */
    public function salesConsultant()
    {
        return $this->belongsTo(User::class, 'sc_code');
    }

    /** The user the quotation is assigned to. */
    public function assignedTo()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * The quoted vehicle model (by code).
     *
     * @return BelongsTo<VehicleModel, $this>
     */
    public function vehicleModel(): BelongsTo
    {
        return $this->belongsTo(VehicleModel::class, 'model_code', 'code');
    }

    /**
     * The quoted variant (by code).
     *
     * @return BelongsTo<Variant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(Variant::class, 'variant_code', 'code');
    }

    /**
     * The quoted colour (by code).
     *
     * @return BelongsTo<Color, $this>
     */
    public function color(): BelongsTo
    {
        return $this->belongsTo(Color::class, 'color_code', 'code');
    }

    /** The quotation's action history (by `quotation_no`). */
    public function actions()
    {
        return $this->hasMany(QuoteAction::class, 'quotation_no', 'quotation_no');
    }

    /** The first action row of the history. */
    public function getLatestActionAttribute()
    {
        return $this->actions()->first();
    }

    /** The inherited `documents` collection plus the `quotation_pdf` collection. */
    public function registerMediaCollections(): void
    {
        parent::registerMediaCollections();

        $this->addMediaCollection('quotation_pdf')
            ->acceptsMimeTypes(['application/pdf'])
            ->singleFile()
            ->useDisk('public');
    }
}
