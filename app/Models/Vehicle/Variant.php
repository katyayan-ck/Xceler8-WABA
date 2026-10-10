<?php

namespace App\Models\Vehicle;

use App\Models\BaseModel;
use App\Models\Traits\HasColumnTransformations;
use App\Models\Utilities\KeyValue\Keyvalue;
use App\Services\KeywordValueService;
use App\Services\Vehicle\VariantService;
use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * One sellable vehicle = one row per colour; `code` is the full OEM code with colour (DEC-048 / DEC-073).
 *
 * @property int $id
 * @property string|null $segment_code
 * @property string|null $sub_segment_code
 * @property string|null $model_code
 * @property string $code
 * @property string|null $color
 * @property string|null $color_code
 * @property string|null $oem_name
 * @property string|null $custom_name
 * @property string|null $display_name
 * @property int|null $permit_id
 * @property string|null $taxi_price
 * @property int|null $fuel_type_id
 * @property int|null $seating_capacity
 * @property int|null $wheels
 * @property int|null $gvw
 * @property string|null $cc_capacity
 * @property string|null $transmission
 * @property string|null $drivetrain
 * @property string|null $motor
 * @property string|null $gst_percent
 * @property string|null $shield_pack
 * @property int|null $body_type_id
 * @property int|null $body_make_id
 * @property bool $is_csd
 * @property string|null $csd_index
 * @property int|null $status_id
 * @property bool $is_active
 * @property-read VehicleModel|null $vehicleModel
 */
class Variant extends BaseModel implements Auditable
{
    use AuditableTrait;   // DEC-108: changes show in System → Audit log
    use CrudTrait;
    use HasColumnTransformations;

    protected $table = 'xlr8_vehicle_variant';

    protected $fillable = [
        'segment_code',
        'sub_segment_code',
        'model_code',

        'code',
        'color',
        'color_code',
        'oem_name',
        'custom_name',
        'display_name',

        'permit_id',
        'taxi_price',
        'fuel_type_id',

        'seating_capacity',
        'wheels',
        'gvw',

        'cc_capacity',
        'transmission',
        'drivetrain',
        'motor',
        'gst_percent',
        'shield_pack',

        'body_type_id',
        'body_make_id',

        'is_csd',
        'csd_index',

        'status_id',
        'is_active',

        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected $casts = [
        'seating_capacity' => 'integer',
        'wheels' => 'integer',
        'gvw' => 'integer',
        'is_csd' => 'boolean',
        'is_active' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /** Field formats, transforms and rules live in the entity service (DEC-050). */
    protected string $entityService = VariantService::class;

    // ── Code-based parent relationships ──────────────────────────

    /** The variant's segment (by code). */
    public function segment()
    {
        return $this->belongsTo(
            Segment::class,
            'segment_code',
            'code'
        );
    }

    /** The variant's sub-segment (by code). */
    public function subSegment()
    {
        return $this->belongsTo(
            SubSegment::class,
            'sub_segment_code',
            'code'
        );
    }

    /** @return BelongsTo<VehicleModel, $this> */
    public function vehicleModel(): BelongsTo
    {
        return $this->belongsTo(
            VehicleModel::class,
            'model_code',
            'code'
        );
    }

    // ── KKV relationships ────────────────────────────────────────

    /** The permit look-up value. */
    public function permit()
    {
        return $this->belongsTo(
            Keyvalue::class,
            'permit_id'
        );
    }

    /** The fuel-type look-up value. */
    public function fuelType()
    {
        return $this->belongsTo(
            Keyvalue::class,
            'fuel_type_id'
        );
    }

    /** The body-type look-up value. */
    public function bodyType()
    {
        return $this->belongsTo(
            Keyvalue::class,
            'body_type_id'
        );
    }

    /** The body-make look-up value. */
    public function bodyMake()
    {
        return $this->belongsTo(
            Keyvalue::class,
            'body_make_id'
        );
    }

    /** The status look-up value. */
    public function statusKkv()
    {
        return $this->belongsTo(
            Keyvalue::class,
            'status_id'
        );
    }

    // ── Color relationships ──────────────────────────────────────

    /** Colours linked through the `variant_colors` pivot. */
    public function colors()
    {
        return $this->belongsToMany(
            Color::class,
            'variant_colors'
        );
    }

    // ── Accessors ────────────────────────────────────────────────

    /** [code => value] of the permit look-ups. */
    public static function getPermitOptions(): array
    {
        return KeywordValueService::getEnum('permit');
    }

    /** [code => value] of the fuel-type look-ups. */
    public static function getFuelTypeOptions(): array
    {
        return KeywordValueService::getEnum('fuel_type');
    }

    /** [code => value] of the body-type look-ups. */
    public static function getBodyTypeOptions(): array
    {
        return KeywordValueService::getEnum('body_type');
    }

    /** [code => value] of the body-make look-ups. */
    public static function getBodyMakeOptions(): array
    {
        return KeywordValueService::getEnum('body_make');
    }

    /** [code => value] of the vehicle-status look-ups. */
    public static function getStatusOptions(): array
    {
        return KeywordValueService::getEnum('vehicle_status');
    }

    /**
     * Derive variant.code from vehicle_info.model_code
     * BM12AH515MB01D00JD → BM12AH515MB01D00
     */
    public static function codeFromModelCode(
        string $vehicleInfoModelCode
    ): string {
        return substr(
            strtoupper(trim($vehicleInfoModelCode)),
            0,
            -2
        );
    }

    /**
     * DEC-092: colour-level gallery (this colour row only). Trim-level images (all colours) live on VehicleTrim.
     */
    public function registerMediaCollections(): void
    {
        parent::registerMediaCollections();
        $this->addMediaCollection('gallery')->useDisk('public')
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp'])
            ->registerMediaConversions(function () {
                $this->addMediaConversion('preview')->width(250)->height(250)->quality(75);
                $this->addMediaConversion('thumb')->width(100)->height(100)->quality(70);
            });
    }
}
