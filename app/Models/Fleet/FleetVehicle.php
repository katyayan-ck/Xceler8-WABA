<?php

namespace App\Models\Fleet;

use App\Models\Admin\Branch;
use App\Models\Admin\Location;
use App\Models\BaseModel;
use App\Models\Traits\HasDataScope;
use App\Models\User;
use App\Services\Fleet\FleetVehicleService;
use App\Support\Facades\DataScope;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * A fleet vehicle (DEC-139, GPS phase G1): a test-drive or staff vehicle with a GPS device. Its own record: make /
 * model / variant / colour as text, with an optional link to the vehicle catalogue (`variant_code`, DEC-137 Q2).
 * Written only through FleetVehicleService; data-scoped by branch / location (DEC-071); audited (DEC-108).
 *
 * @property int $id
 * @property string $chassis_no
 * @property ?string $registration_no
 * @property string $make
 * @property string $model_name
 * @property ?string $variant_name
 * @property ?string $variant_code
 * @property ?string $colour
 * @property ?string $fastag_no
 * @property string $category TD | STAFF
 * @property string $status ACTIVE | WORKSHOP | RETIRED
 * @property string $branch_code
 * @property ?string $location_code
 * @property int $fitment_odometer
 * @property int $current_odometer
 * @property mixed $current_odometer_at
 * @property ?string $remarks
 */
class FleetVehicle extends BaseModel implements Auditable
{
    use AuditableTrait;   // DEC-108: category / status changes show in System → Audit log (FLT-VEH-04)
    use HasDataScope;

    public const CATEGORIES = ['TD' => 'Test Drive', 'STAFF' => 'Staff'];

    public const STATUSES = ['ACTIVE' => 'Active', 'WORKSHOP' => 'In workshop', 'RETIRED' => 'Retired'];

    protected $table = 'xlr8_flt_vehicles';

    protected string $entityService = FleetVehicleService::class;

    protected $fillable = [
        'chassis_no', 'registration_no', 'make', 'model_name', 'variant_name', 'variant_code', 'colour', 'fastag_no',
        'category', 'status', 'branch_code', 'location_code', 'fitment_odometer', 'current_odometer', 'current_odometer_at',
        'remarks',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'fitment_odometer' => 'integer',
            'current_odometer' => 'integer',
            'current_odometer_at' => 'datetime',
        ]);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_code', 'code');
    }

    /** @return BelongsTo<Location, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_code', 'code');
    }

    /** @return HasMany<FleetDevice, $this> */
    public function devices(): HasMany
    {
        return $this->hasMany(FleetDevice::class, 'vehicle_id');
    }

    /**
     * The device fitted now (not removed), if any.
     *
     * @return HasOne<FleetDevice, $this>
     */
    public function activeDevice(): HasOne
    {
        return $this->hasOne(FleetDevice::class, 'vehicle_id')->whereNull('removed_at')->latestOfMany();
    }

    /** @return HasMany<FleetAssignment, $this> */
    public function assignments(): HasMany
    {
        return $this->hasMany(FleetAssignment::class, 'vehicle_id');
    }

    /** @return HasMany<FleetOdometerReading, $this> */
    public function odometerReadings(): HasMany
    {
        return $this->hasMany(FleetOdometerReading::class, 'vehicle_id');
    }

    /** "Make Model Variant (REG-NO)" for lists and pickers. */
    public function displayName(): string
    {
        $name = trim(implode(' ', array_filter([$this->make, $this->model_name, $this->variant_name])));

        return $this->registration_no ? "{$name} ({$this->registration_no})" : $name;
    }

    /**
     * Who may see this vehicle's attached documents (odometer photos, later trip evidence): fleet viewers inside the
     * vehicle's data scope (DocsService::canView → ChatService::canView → this).
     */
    public function chatCanView(int $userId): bool
    {
        $user = User::query()->find($userId);

        return $user !== null && $user->can('flt.fveh.vw') && $this->inScopeOf($user);
    }

    /** Whether the vehicle's branch / location is in the user's data scope (DEC-142: also used by trips). */
    public function inScopeOf(User $user): bool
    {
        $scope = DataScope::for($user);
        $branches = $scope->allowed('branch');
        $locations = $scope->allowed('location');

        return ($branches === null || in_array($this->branch_code, $branches, true))
            && ($locations === null || $this->location_code === null || in_array($this->location_code, $locations, true));
    }
}
