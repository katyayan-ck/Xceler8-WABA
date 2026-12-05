<?php

namespace App\Models\Fleet;

use App\Models\BaseModel;
use App\Models\CRM\TestDrive;
use App\Models\Traits\HasDataScope;
use App\Models\Traits\HasDocuments;
use App\Models\User;
use App\Services\Fleet\Trip\FleetTripService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A test-drive trip (DEC-142, FRS FLT-TRP): a test drive champion takes a TD vehicle out with start evidence, runs
 * zero or more test drives, and closes it with end evidence; the GPS track gives the test-drive / free-run km. Evidence
 * and customer photos are Docs slots on the trip (`trip_{start|end}_{item}`, `td_customer_{testDriveId}`). Written only
 * through FleetTripService; follows its vehicle's data scope.
 *
 * @property int $id
 * @property string $trip_no
 * @property int $vehicle_id
 * @property int $user_id
 * @property string $status
 * @property string $start_tehsil
 * @property mixed $start_at
 * @property int $start_odometer
 * @property ?float $start_gps_odometer
 * @property ?float $start_lat
 * @property ?float $start_lng
 * @property ?string $end_tehsil
 * @property mixed $end_at
 * @property ?int $end_odometer
 * @property ?float $end_gps_odometer
 * @property ?float $end_lat
 * @property ?float $end_lng
 * @property ?float $td_distance_km
 * @property ?float $free_distance_km
 * @property ?float $total_distance_km
 * @property ?string $remarks
 * @property ?string $damage_remarks_start
 * @property ?string $damage_remarks_end
 * @property-read FleetVehicle|null $vehicle
 * @property-read User|null $user
 */
class FleetTrip extends BaseModel
{
    use HasDataScope;
    use HasDocuments;

    public const STATUSES = ['OPEN', 'CLOSED'];

    protected $table = 'xlr8_flt_trips';

    protected string $entityService = FleetTripService::class;

    protected $fillable = ['trip_no', 'vehicle_id', 'user_id', 'status', 'start_tehsil', 'start_at', 'start_odometer', 'start_gps_odometer',
        'start_lat', 'start_lng', 'end_tehsil', 'end_at', 'end_odometer', 'end_gps_odometer', 'end_lat', 'end_lng', 'td_distance_km',
        'free_distance_km', 'total_distance_km', 'remarks', 'damage_remarks_start', 'damage_remarks_end'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return array_merge(parent::casts(), ['start_at' => 'datetime', 'end_at' => 'datetime', 'start_odometer' => 'integer',
            'end_odometer' => 'integer', 'start_gps_odometer' => 'float', 'end_gps_odometer' => 'float', 'start_lat' => 'float',
            'start_lng' => 'float', 'end_lat' => 'float', 'end_lng' => 'float', 'td_distance_km' => 'float',
            'free_distance_km' => 'float', 'total_distance_km' => 'float']);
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

    /** @return HasMany<TestDrive, $this> */
    public function testDrives(): HasMany
    {
        return $this->hasMany(TestDrive::class, 'fleet_trip_id')->orderBy('id');
    }

    /**
     * @param  Builder<FleetTrip>  $query
     * @return Builder<FleetTrip>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', 'OPEN');
    }

    public function isOpen(): bool
    {
        return $this->status === 'OPEN';
    }

    /** Who may see the trip's evidence: its champion, or trip viewers inside the vehicle's data scope. */
    public function chatCanView(int $userId): bool
    {
        if ($this->user_id === $userId) {
            return true;
        }
        $user = User::query()->find($userId);

        return $user !== null && $user->can('flt.trip.vw') && $this->vehicle !== null && $this->vehicle->inScopeOf($user);
    }
}
