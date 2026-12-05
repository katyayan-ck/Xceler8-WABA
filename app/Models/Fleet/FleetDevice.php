<?php

namespace App\Models\Fleet;

use App\Models\BaseModel;
use App\Models\Traits\HasDataScope;
use App\Services\Fleet\FleetDeviceService;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A GPS device fitted to a fleet vehicle (DEC-139). `provider` is the GPS driver key (DEC-137 Q8: the provider sits
 * behind a wrapper). One active device per vehicle; a removed device keeps `removed_at`. Written only through
 * FleetDeviceService; follows its vehicle's data scope.
 *
 * @property int $id
 * @property int $vehicle_id
 * @property string $provider
 * @property string $device_id
 * @property ?string $imei
 * @property ?string $sim_no
 * @property mixed $fitted_on
 * @property ?int $fitment_odometer
 * @property mixed $removed_at
 * @property ?string $remarks
 * @property mixed $last_seen_at written by GpsEventService (DEC-140)
 * @property ?float $last_lat
 * @property ?float $last_lng
 * @property ?float $last_speed_kmh
 * @property ?bool $last_moving
 * @property ?bool $last_ignition
 * @property ?float $last_odometer_km
 */
class FleetDevice extends BaseModel
{
    use HasDataScope;

    protected $table = 'xlr8_flt_devices';

    protected string $entityService = FleetDeviceService::class;

    protected $fillable = ['vehicle_id', 'provider', 'device_id', 'imei', 'sim_no', 'fitted_on', 'fitment_odometer', 'removed_at', 'remarks'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return array_merge(parent::casts(), ['fitted_on' => 'date', 'removed_at' => 'datetime', 'fitment_odometer' => 'integer',
            'last_seen_at' => 'datetime', 'last_lat' => 'float', 'last_lng' => 'float', 'last_speed_kmh' => 'float', 'last_moving' => 'boolean',
            'last_ignition' => 'boolean', 'last_odometer_km' => 'float']);
    }

    /** @return BelongsTo<FleetVehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(FleetVehicle::class, 'vehicle_id');
    }
}
