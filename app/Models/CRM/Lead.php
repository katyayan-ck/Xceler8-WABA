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
use Illuminate\Support\Facades\Cache;

/** A lead (before it becomes an enquiry): source, assignee, verification, vehicle interest; data-scoped (DEC-071). */
class Lead extends BaseModel
{
    // DEC-071: filtered by the signed-in user's data scope (config/data_scope.php)

    // Timeline via the Chat utility (DEC-068). HasColumnTransformations stays off: it would change stored values.
    use HasCommunications;
    use HasDataScope;

    protected $table = 'xlr8_crm_leads';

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

    protected array $columnTransformations = [
        'first_name' => 'trim|ucwords',
        'last_name' => 'trim|ucwords',
        'mobile' => 'trim',
        'email' => 'trim|lowercase',
        'model_code' => 'uppercase|trim',
        'variant_code' => 'uppercase|trim',
        'color_code' => 'uppercase|trim',
        'source_code' => 'uppercase|trim',
    ];

    public const STATUS_NEW = 'new';

    public const STATUS_IN_FOLLOWUP = 'in_followup';

    public const STATUS_QUOTATION_SENT = 'quotation_sent';

    public const STATUS_BOOKING_DONE = 'booking_done';

    public const STATUS_OTF_GENERATED = 'otf_generated';

    public const STATUS_LOST = 'lost';

    public const STATUS_CANCELLED = 'cancelled';

    // ==================== RELATIONSHIPS (Code-based) ====================
    /** The lead's source (by code). */
    public function source()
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

    // public function getStatusLabelAttribute(): string
    // {
    //     return app(\App\Services\KeywordValueService::class)->getEnum('LEAD_STATUS', $this->status)
    //         ?? ucfirst(str_replace('_', ' ', $this->status));
    // }

    // ==================== CACHING ====================
    /** How many open leads a user has (cached 5 minutes). */
    public static function getOpenCountByConsultant(int $userId): int
    {
        return Cache::remember("crm_lead_open_count_{$userId}", 300, function () use ($userId) {
            return self::open()->forFsc($userId)->count();
        });
    }

    /** Forget a user's cached open-lead count. */
    public static function clearConsultantCache(int $userId): void
    {
        Cache::forget("crm_lead_open_count_{$userId}");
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
        return $this->belongsTo(
            Variant::class,
            'variant_code',
            'code'
        );
    }

    /** The colour of interest (by code). */
    public function color()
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
        return $this->variant?->display_name
            ?? $this->variant?->custom_name
            ?? $this->variant?->oem_name;
    }

    /** The colour's name, or null. */
    public function getColorNameAttribute()
    {
        return $this->color?->name;
    }
}
