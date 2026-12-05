<?php

namespace App\Models\CRM;

use App\Models\BaseModel;
use App\Models\Traits\HasColumnTransformations;
use App\Models\Traits\HasCommunications;
use App\Models\Traits\HasDataScope;
use App\Models\User;
use App\Models\Vehicle\Color;
use App\Models\Vehicle\Segment;
use App\Models\Vehicle\Variant;
use App\Models\Vehicle\VehicleModel;
use App\Services\Sales\Lead\LeadService;
use App\Services\Vehicle\VehicleService;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A lead (before it becomes an enquiry): source, assignee, verification, vehicle interest; data-scoped (DEC-071).
 *
 * @property mixed $first_name
 * @property mixed $last_name
 * @property mixed $lead_no
 * @property mixed $model_code
 * @property mixed $segment_code
 * @property mixed $status
 * @property mixed $variant_code
 * @property mixed $color_code
 */
class Lead extends BaseModel
{
    // DEC-071: filtered by the signed-in user's data scope (config/data_scope.php)

    // Timeline via the Chat utility (DEC-068). HasColumnTransformations stays off: it would change stored values.
    use HasCommunications;
    use HasDataScope;

    protected $table = 'xlr8_crm_leads';

    /** BaseModel's hooks, plus DEC-165: the variant dropdown sends the variant code — store the chosen colour's full code. */
    protected static function booted(): void
    {
        parent::booted();
        static::saving(function (self $lead): void {
            if (filled($lead->variant_code) && $lead->isDirty(['variant_code', 'color_code'])) {
                $lead->variant_code = app(VehicleService::class)->colourVariantCode((string) $lead->variant_code, $lead->color_code);
            }
        });
    }

    protected $fillable = [
        'lead_no',
        'capture_date',
        'source_code',
        'referral_details',
        'first_name',
        'last_name',
        'mobile',
        'email',
        'occupation',
        'segment_code',
        'model_code',
        'variant_code',
        'color_code',
        'expected_delivery_date',
        'notes',
        'status',
        'priority',
        'verified_by',
        'verified_at',
        'conversion_notes',
        'assigned_to',
        'assigned_at',
    ];

    protected $casts = [];

    /** Add the lead's casts to the inherited ones. */
    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->casts = array_merge($this->casts, [
            'capture_date' => 'date',
            'expected_delivery_date' => 'date',
            'verified_at' => 'datetime',
            'assigned_at' => 'datetime',
        ]);
    }

    /** DEC-050 / DEC-177: the field rules and transforms live in the entity service (the only write path). */
    protected string $entityService = LeadService::class;

    public const STATUS_NEW = 'new';

    public const STATUS_IN_FOLLOWUP = 'in_followup';

    public const STATUS_QUOTATION_SENT = 'quotation_sent';

    public const STATUS_BOOKING_DONE = 'booking_done';

    public const STATUS_OTF_GENERATED = 'otf_generated';

    public const STATUS_LOST = 'lost';

    public const STATUS_CANCELLED = 'cancelled';

    // ==================== RELATIONSHIPS (Code-based) ====================
    /**
     * The lead's source (by code).
     *
     * @return BelongsTo<LeadSource, $this>
     */
    public function source(): BelongsTo
    {
        return $this->belongsTo(LeadSource::class, 'source_code', 'code');
    }

    /** The user the lead is assigned to. */
    public function assignedTo()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** The user who verified the lead. */
    public function verifiedBy()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /** The enquiry created from the lead, if any. */
    public function enquiry()
    {
        return $this->hasOne(Enquiry::class, 'lead_id');
    }

    // ==================== SCOPES ====================
    /** Leads not lost, cancelled or booked. */
    public function scopeOpen($query)
    {
        return $query->whereNotIn('status', [self::STATUS_LOST, self::STATUS_CANCELLED, self::STATUS_BOOKING_DONE]);
    }

    /** Leads assigned to one user. */
    public function scopeForFsc($query, int $userId)
    {
        return $query->where('assigned_to', $userId);
    }

    /** Leads with one status. */
    public function scopeByStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    // ==================== ACCESSORS ====================
    /** First and last name joined. */
    public function getFullNameAttribute(): string
    {
        return trim($this->first_name.' '.($this->last_name ?? ''));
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
        return $this->belongsTo(
            Variant::class,
            'variant_code',
            'code'
        );
    }

    /**
     * The colour of interest (by code).
     *
     * @return BelongsTo<Color, $this>
     */
    public function color(): BelongsTo
    {
        return $this->belongsTo(
            Color::class,
            'color_code',
            'code'
        );
    }

    /** The model's name, or null. */
    public function getModelNameAttribute()
    {
        return $this->model?->name;
    }

    /** The variant's display / custom name, or null. */
    public function getVariantNameAttribute()
    {
        return $this->variant->display_name
            ?? $this->variant->custom_name
            ?? $this->variant?->oem_name;
    }

    /** The colour's name, or null. */
    public function getColorNameAttribute()
    {
        return $this->color?->name;
    }
}
