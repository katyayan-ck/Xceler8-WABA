<?php

namespace App\Models\Vehicle;

use App\Models\BaseModel;
use App\Models\Traits\HasColumnTransformations;
use App\Models\Utilities\KeyValue\Keyvalue;
use App\Services\KeywordValueService;
use App\Services\Vehicle\VariantService;
use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Builder;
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
 * @property string|null $color_hex DEC-205: #RRGGBB, blank = guessed from the colour name
 * @property string|null $stem_code DEC-236: the OEM code without its colour (LMM TZU: the full code)
 * @property string|null $colours DEC-236: the variant's colours, CODE:Name,…
 * @property string|null $accessories_pack DEC-277: the accessories pack value (₹, DECIMAL 15,2), blank = no rule
 * @property string|null $full_codes DEC-276: every full OEM code with colour, space-separated — search only, set by VariantService
 * @property string|null $merged_into DEC-236: on a merged colour row, the variant's code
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
 * @property int|null $status_id DEC-278: the only on-sale flag (FRESH, INCOMPLETE, ACTIVE, INACTIVE, DISCONTINUED)
 * @property-read bool $is_active DEC-278: read-only — true when the status is ACTIVE (the column was dropped)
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
        'color_hex',   // DEC-205: #RRGGBB, blank = guessed from the colour name on screen
        'stem_code',   // DEC-236: the OEM code without its colour (LMM TZU: the full code)
        'colours',     // DEC-236: the variant's colours, CODE:Name,…
        'full_codes',  // DEC-276: hidden, search only (VariantService::fullCodes())
        'accessories_pack', // DEC-277: ₹ — the accessories discount needs pack × Acc Dsc Elg chosen
        'merged_into', // DEC-236: on a colour row merged into its variant (that row is soft-deleted)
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

        'status_id',   // DEC-278: the only on-sale flag (no is_active column)

        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected $casts = [
        'seating_capacity' => 'integer',
        'wheels' => 'integer',
        'gvw' => 'integer',
        'is_csd' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /** Field formats, transforms and rules live in the entity service (DEC-050). */
    protected string $entityService = VariantService::class;

    /** DEC-236: set on the per-colour views VehicleService builds from a merged variant — they are never saved. */
    public bool $isColourView = false;

    /**
     * Refuse to save a per-colour view (it shares the variant's id; saving it would rewrite the variant).
     *
     * @param  array<string, mixed>  $options
     */
    public function save(array $options = []): bool
    {
        if ($this->isColourView) {
            throw new \LogicException('A colour view of variant '.$this->getOriginal('code').' cannot be saved — save the variant itself (DEC-236).');
        }

        return parent::save($options);
    }

    // ── Code-based parent relationships ──────────────────────────

    /**
     * The variant's segment (by code).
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
     * The variant's sub-segment (by code).
     *
     * @return BelongsTo<SubSegment, $this>
     */
    public function subSegment(): BelongsTo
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

    /**
     * The permit look-up value.
     *
     * @return BelongsTo<Keyvalue, $this>
     */
    public function permit(): BelongsTo
    {
        return $this->belongsTo(
            Keyvalue::class,
            'permit_id'
        );
    }

    /**
     * The fuel-type look-up value.
     *
     * @return BelongsTo<Keyvalue, $this>
     */
    public function fuelType(): BelongsTo
    {
        return $this->belongsTo(
            Keyvalue::class,
            'fuel_type_id'
        );
    }

    /**
     * The body-type look-up value.
     *
     * @return BelongsTo<Keyvalue, $this>
     */
    public function bodyType(): BelongsTo
    {
        return $this->belongsTo(
            Keyvalue::class,
            'body_type_id'
        );
    }

    /**
     * The body-make look-up value.
     *
     * @return BelongsTo<Keyvalue, $this>
     */
    public function bodyMake(): BelongsTo
    {
        return $this->belongsTo(
            Keyvalue::class,
            'body_make_id'
        );
    }

    /**
     * The status look-up value.
     *
     * @return BelongsTo<Keyvalue, $this>
     */
    public function statusKkv(): BelongsTo
    {
        return $this->belongsTo(
            Keyvalue::class,
            'status_id'
        );
    }

    // ── Status (DEC-278) ─────────────────────────────────────────

    /** The VEHICLE_STATUS key-value id of a status code (cached), or null when the key value is missing. */
    public static function statusId(string $code): ?int
    {
        $id = KeywordValueService::getValueId('VEHICLE_STATUS', strtoupper($code), false);

        return $id !== null ? (int) $id : null;
    }

    /**
     * DEC-278: on sale = status ACTIVE (replaces BaseModel's `is_active` scope — the variant has no such column).
     *
     *   Variant::query()->active()->pluck('code');
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('status_id'), self::statusId('ACTIVE') ?? 0);
    }

    /** DEC-278: not on sale — any status but ACTIVE (FRESH, INCOMPLETE, INACTIVE, DISCONTINUED, none). */
    public function scopeInactive(Builder $query): Builder
    {
        $active = self::statusId('ACTIVE') ?? 0;

        return $query->where(fn (Builder $q) => $q->whereNull($this->qualifyColumn('status_id'))->orWhere($this->qualifyColumn('status_id'), '!=', $active));
    }

    /** DEC-278: vehicles whose status is one of these codes. */
    public function scopeWithStatus(Builder $query, string ...$codes): Builder
    {
        return $query->whereIn($this->qualifyColumn('status_id'), array_values(array_filter(array_map(fn (string $c) => self::statusId($c), $codes))));
    }

    /** DEC-278: whether the vehicle is on sale (status ACTIVE). */
    public function isOnSale(): bool
    {
        $active = self::statusId('ACTIVE');

        return $active !== null && (int) $this->status_id === $active;
    }

    /** DEC-278: `$variant->is_active` reads the status (read-only; there is no column to write). */
    public function getIsActiveAttribute(): bool
    {
        return $this->isOnSale();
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
