<?php

namespace App\Models\Vehicle;

use App\Models\BaseModel;
use App\Services\Vehicle\VehicleService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * An accessory (part no., name, group, price, GST); where it applies is in its scope rows. Written through AccessoryItemService (DEC-083).
 *
 * @property mixed $discount
 * @property mixed $display_name
 * @property mixed $item
 * @property mixed $mrp
 * @property mixed $ndp
 * @property mixed $part_no
 * @property mixed $set_qty
 * @property mixed $status
 * @property mixed $type
 * @property mixed $wef_date
 */
class Accessory extends BaseModel
{
    protected $table = 'xlr8_vehicle_accessories';

    /** xlr8_vehicle_accessories.type enum, per the column's own DB comment. */
    public const TYPE_ACCESSORY = 'Accessory';

    public const TYPE_CERAMIC = 'Ceramic';

    public const TYPE_PPF = 'PPF';

    public const TYPE_MAXICARE = 'Maxicare';

    public const TYPE_GPS_VLTD = 'GPS_VLTD';

    public const TYPE_RTO_TAPE = 'RTO_Tape';

    public const TYPE_KAZAM = 'Kazam';

    /** Every catalog type. */
    public const ALL_TYPES = [
        self::TYPE_ACCESSORY,
        self::TYPE_CERAMIC,
        self::TYPE_PPF,
        self::TYPE_MAXICARE,
        self::TYPE_GPS_VLTD,
        self::TYPE_RTO_TAPE,
        self::TYPE_KAZAM,
    ];

    /**
     * The default "all"/"bundle" type set. Excludes RTO_Tape/Kazam, which
     * AccessoryService::listByType() docs as fetched explicitly, not as part
     * of the default bundle listing.
     */
    public const BUNDLE_TYPES = [
        self::TYPE_ACCESSORY,
        self::TYPE_CERAMIC,
        self::TYPE_PPF,
        self::TYPE_MAXICARE,
        self::TYPE_GPS_VLTD,
    ];

    protected $fillable = [
        'part_no', 'type', 'display_name', 'item', 'ndp', 'mrp', 'set_qty',
        'discount', 'details', 'bundle', 'status', 'wef_date', 'created_by', 'updated_by', 'deleted_by',   // wef_date: DEC-217, BUG-301
    ];

    protected $casts = [
        'ndp' => 'decimal:2',
        'mrp' => 'decimal:2',
        'set_qty' => 'integer',
        'discount' => 'decimal:2',
        'bundle' => 'boolean',
        'status' => 'integer',
        'wef_date' => 'date',   // DEC-217, BUG-301
    ];

    /**
     * The accessory's vehicle scope rows (by `part_no`).
     *
     * @return HasMany<AccessoryScope, $this>
     */
    public function scopes(): HasMany
    {
        return $this->hasMany(AccessoryScope::class, 'part_no', 'part_no');
    }

    /** Active (status 1), not deleted accessories. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 1)->whereNull('deleted_at');
    }

    /** Active accessories that apply to a segment / model / variant (any filter may be null). */
    public static function getAccessories(?string $segment = null, ?string $model = null, ?string $variant = null): Collection
    {
        return self::where('status', 1)
            ->whereHas('scopes', function ($q) use ($segment, $model, $variant) {
                $q->where('status', 1)
                    ->where(function ($sq) use ($segment) {
                        $sq->where('segment_code', $segment)->orWhereNull('segment_code');
                    })
                    ->when($model, fn ($sq) => $sq->where(function ($sq2) use ($model) {
                        $sq2->where('model_code', $model)->orWhereNull('model_code');
                    }))
                    ->when($variant, fn ($sq) => $sq->where(function ($sq2) use ($variant) {
                        // DEC-165: the variant may come as its variant code (dropdowns) or a colour's full code
                        $vehicles = app(VehicleService::class);
                        $codes = $vehicles->variantRows($variant, false)->pluck('code');
                        $any = $codes->merge($codes->map(fn ($c) => $vehicles->variantKey($c)))->push($variant)->unique()->values()->all();
                        $sq2->whereIn('variant_code', $any)->orWhereNull('variant_code');
                    }));
            })
            ->with('scopes')
            ->get(['part_no', 'item', 'display_name', 'ndp', 'mrp']);
    }
}
