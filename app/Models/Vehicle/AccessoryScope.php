<?php

namespace App\Models\Vehicle;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Where an accessory applies: segment / model / variant codes and validity. Written through AccessoryScopeService.
 *
 * @property int $id
 * @property string $part_no
 * @property string|null $segment_code
 * @property string|null $model_code
 * @property string|null $variant_code
 * @property string|null $permit
 * @property mixed $status
 */
class AccessoryScope extends BaseModel
{
    protected $table = 'xlr8_vehicle_accessory_scopes';

    protected $fillable = [
        'part_no', 'segment_code', 'model_code', 'variant_code', 'permit',   // permit was missing — silently dropped (BUG-204)
        'status', 'created_by', 'updated_by', 'deleted_by',
    ];

    /** The accessory (by `part_no`). */
    public function accessory(): BelongsTo
    {
        return $this->belongsTo(Accessory::class, 'part_no', 'part_no');
    }

    /** The scope's segment (by code). */
    public function segment(): BelongsTo
    {
        return $this->belongsTo(Segment::class, 'segment_code', 'code');
    }

    /** The scope's vehicle model (by code). */
    public function model(): BelongsTo
    {
        return $this->belongsTo(VehicleModel::class, 'model_code', 'code');
    }

    /** The scope's variant (by code). */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(Variant::class, 'variant_code', 'code');
    }

    /** Active (status 1), not deleted scope rows. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 1)->whereNull('deleted_at');
    }
}
