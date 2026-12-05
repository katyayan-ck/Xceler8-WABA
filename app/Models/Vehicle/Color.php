<?php

namespace App\Models\Vehicle;

use App\Models\BaseModel;
use App\Models\Traits\HasColumnTransformations;
use App\Services\Vehicle\ColorService;
use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A colour master row (`xlr8_vehicle_color`); the colour sold is the variant's `color_code` (DEC-060). The colour master
 * screen was retired (DEC-216, D-15); the table and this model stay for the lead form's colour reference (D-18 on hold)
 * and the Track B migration.
 *
 * @property string|null $code
 * @property string|null $name
 * @property mixed $is_active
 */
class Color extends BaseModel
{
    use CrudTrait;
    use HasColumnTransformations;

    protected $table = 'xlr8_vehicle_color';

    protected $fillable = [
        'segment_code',
        'sub_segment_code',
        'model_code',
        'variant_code',

        'code',
        'name',
        'hex_code',
        'image',

        'is_active',

        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /** DEC-050 / DEC-177: the field rules and transforms live in the entity service (the only write path). */
    protected string $entityService = ColorService::class;

    /**
     * The colour's segment (by code).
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
     * The colour's sub-segment (by code).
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

    /**
     * The colour's vehicle model (by code).
     *
     * @return BelongsTo<VehicleModel, $this>
     */
    public function vehicleModel(): BelongsTo
    {
        return $this->belongsTo(
            VehicleModel::class,
            'model_code',
            'code'
        );
    }

    /**
     * The colour's variant (by code).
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
     * Extract color.code from vehicle_info.model_code
     * BM12AH515MB01D00JD → JD
     */
    public static function codeFromModelCode(
        string $vehicleInfoModelCode
    ): string {
        return strtoupper(
            substr(
                trim($vehicleInfoModelCode),
                -2
            )
        );
    }
}
