<?php

namespace App\Models\Fleet;

use App\Models\Traits\HasDataScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One GPS reading of a fleet vehicle (DEC-140): the append-only position log, unique per provider + event id (ingest
 * is idempotent). Written only by GpsEventService; never edited (a plain Model — a log without update / delete audit,
 * the project database rules). Follows its vehicle's data scope.
 *
 * @property int $id
 * @property string $provider
 * @property string $event_id
 * @property int $device_row_id
 * @property int $vehicle_id
 * @property string $event_type
 * @property mixed $recorded_at
 * @property ?float $lat
 * @property ?float $lng
 * @property ?float $speed_kmh
 * @property ?bool $moving
 * @property ?bool $ignition
 * @property ?float $odometer_km
 */
class FleetPosition extends Model
{
    use HasDataScope;

    public const UPDATED_AT = null;

    protected $table = 'xlr8_flt_positions';

    protected $fillable = ['provider', 'event_id', 'device_row_id', 'vehicle_id', 'event_type', 'recorded_at', 'lat', 'lng',
        'speed_kmh', 'moving', 'ignition', 'odometer_km'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['recorded_at' => 'datetime', 'lat' => 'float', 'lng' => 'float', 'speed_kmh' => 'float', 'moving' => 'boolean',
            'ignition' => 'boolean', 'odometer_km' => 'float'];
    }

    /** @return BelongsTo<FleetVehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(FleetVehicle::class, 'vehicle_id');
    }
}
