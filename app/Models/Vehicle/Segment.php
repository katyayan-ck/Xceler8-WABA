<?php

namespace App\Models\Vehicle;

use App\Models\BaseModel;
use App\Models\Traits\HasColumnTransformations;
use App\Models\Traits\HasCommunications;
use App\Services\Vehicle\SegmentService;
use Backpack\CRUD\app\Models\Traits\CrudTrait;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property int $id
 * @property string $code
 * @property string|null $name
 * @property string|null $description
 * @property string|null $sales_waba_id WhatsApp phone number id of the Sales team (DEC-270)
 * @property string|null $service_waba_id WhatsApp phone number id of the Service team (DEC-270)
 * @property string|null $insurance_waba_id WhatsApp phone number id of the Insurance team (DEC-270)
 * @property bool $is_active
 */
class Segment extends BaseModel implements Auditable
{
    use AuditableTrait;   // DEC-108: changes show in System → Audit log
    use CrudTrait;
    use HasColumnTransformations;
    use HasCommunications;

    protected $table = 'xlr8_vehicle_segment';

    protected $fillable = [
        'code',
        'name',
        'description',
        'sales_waba_id',
        'service_waba_id',
        'insurance_waba_id',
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

    /** Field formats, transforms and rules live in the entity service (DEC-050). */
    protected string $entityService = SegmentService::class;

    /** The segment's sub-segments. */
    public function subSegments()
    {
        return $this->hasMany(
            SubSegment::class,
            'segment_code',
            'code'
        );
    }

    /** The segment's models. */
    public function vehicleModels()
    {
        return $this->hasMany(
            VehicleModel::class,
            'segment_code',
            'code'
        );
    }

    /** The segment's variants. */
    public function variants()
    {
        return $this->hasMany(
            Variant::class,
            'segment_code',
            'code'
        );
    }

    /**
     * Generate a stable code from segment name
     * BEV → BEV
     * PERSONAL → PERSL
     * COMMERCIAL → COMML
     * LMM → LMM
     */
    public static function generateCode(string $name): string
    {
        $map = [
            'BEV' => 'BEV',
            'PERSONAL' => 'PERSL',
            'COMMERCIAL' => 'COMML',
            'LMM' => 'LMM',
        ];

        $upper = strtoupper(trim($name));

        return $map[$upper]
            ?? strtoupper(
                substr(
                    preg_replace('/[^A-Za-z0-9]/', '', $name),
                    0,
                    5
                )
            );
    }
}
