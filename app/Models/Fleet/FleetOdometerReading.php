<?php

namespace App\Models\Fleet;

use App\Models\BaseModel;
use App\Models\Traits\HasDataScope;
use App\Models\Traits\HasDocuments;
use App\Services\Fleet\FleetOdometerService;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One odometer reading of a fleet vehicle (DEC-139, FRS FLT-VEH-03): the km, when, why (MANUAL / FITMENT / HANDOVER /
 * TRIP) and remarks; the photo is the Docs slot `odometer_photo`. Readings are never edited — a correction is a new
 * reading with remarks. Written only through FleetOdometerService; follows its vehicle's data scope.
 *
 * @property int $id
 * @property int $vehicle_id
 * @property int $reading
 * @property mixed $read_at
 * @property string $source
 * @property ?string $remarks
 */
class FleetOdometerReading extends BaseModel
{
    use HasDataScope;
    use HasDocuments;

    public const SOURCES = ['MANUAL', 'FITMENT', 'HANDOVER', 'TRIP'];

    protected $table = 'xlr8_flt_odometer_readings';

    protected string $entityService = FleetOdometerService::class;

    protected $fillable = ['vehicle_id', 'reading', 'read_at', 'source', 'remarks'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return array_merge(parent::casts(), ['reading' => 'integer', 'read_at' => 'datetime']);
    }

    /** @return BelongsTo<FleetVehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(FleetVehicle::class, 'vehicle_id');
    }

    /** The photo follows the vehicle (DocsService::canView → ChatService::canView). */
    public function chatCanView(int $userId): bool
    {
        return $this->vehicle !== null && $this->vehicle->chatCanView($userId);
    }
}
