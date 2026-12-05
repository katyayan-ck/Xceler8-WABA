<?php

namespace App\Models\Fleet;

use App\Models\BaseModel;
use App\Models\Traits\HasDataScope;
use App\Models\User;
use App\Services\Fleet\Staff\FleetStaffService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An official run of a staff vehicle (DEC-144, FRS FLT-STF-02 / 03): the custodian switched the vehicle to Official with
 * a start location, destination and purpose; switching back to Personal closes it with its km from the GPS track.
 * Written only through FleetStaffService; follows its vehicle's data scope.
 *
 * @property int $id
 * @property string $run_no
 * @property int $vehicle_id
 * @property int $user_id
 * @property string $status
 * @property string $start_location
 * @property string $destination
 * @property string $purpose
 * @property mixed $start_at
 * @property ?float $start_lat
 * @property ?float $start_lng
 * @property mixed $end_at
 * @property ?float $end_lat
 * @property ?float $end_lng
 * @property ?float $distance_km
 * @property ?string $remarks
 * @property-read FleetVehicle|null $vehicle
 * @property-read User|null $user
 */
class FleetOfficialRun extends BaseModel
{
    use HasDataScope;

    public const STATUSES = ['OPEN', 'CLOSED'];

    protected $table = 'xlr8_flt_official_runs';

    protected string $entityService = FleetStaffService::class;

    protected $fillable = ['run_no', 'vehicle_id', 'user_id', 'status', 'start_location', 'destination', 'purpose', 'start_at', 'start_lat',
        'start_lng', 'end_at', 'end_lat', 'end_lng', 'distance_km', 'remarks'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return array_merge(parent::casts(), ['start_at' => 'datetime', 'end_at' => 'datetime', 'start_lat' => 'float', 'start_lng' => 'float',
            'end_lat' => 'float', 'end_lng' => 'float', 'distance_km' => 'float']);
    }

    /** @return BelongsTo<FleetVehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(FleetVehicle::class, 'vehicle_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @param  Builder<FleetOfficialRun>  $query
     * @return Builder<FleetOfficialRun>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', 'OPEN');
    }

    public function isOpen(): bool
    {
        return $this->status === 'OPEN';
    }
}
