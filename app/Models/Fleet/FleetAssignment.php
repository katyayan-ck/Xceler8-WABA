<?php

namespace App\Models\Fleet;

use App\Models\BaseModel;
use App\Models\Traits\HasDataScope;
use App\Models\User;
use App\Services\Fleet\FleetAssignmentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Who may do what on a fleet vehicle (DEC-139, FRS FLT-ROL-02): a user with a role — TDC (test drive champion), MON
 * (monitor) or STF (staff user / custodian) — from a date. Ending an assignment keeps the row (valid_to, inactive).
 * Written only through FleetAssignmentService; follows its vehicle's data scope.
 *
 * @property int $id
 * @property int $vehicle_id
 * @property int $user_id
 * @property string $role TDC | MON | STF
 * @property mixed $valid_from
 * @property mixed $valid_to
 * @property bool $is_active
 * @property mixed $starts_at exact custody start (DEC-144)
 * @property mixed $ends_at exact custody end (DEC-144)
 * @property ?string $remarks
 */
class FleetAssignment extends BaseModel
{
    use HasDataScope;

    public const ROLES = ['TDC' => 'Test Drive Champion', 'MON' => 'Vehicle Monitor', 'STF' => 'Staff User'];

    protected $table = 'xlr8_flt_assignments';

    protected string $entityService = FleetAssignmentService::class;

    protected $fillable = ['vehicle_id', 'user_id', 'role', 'valid_from', 'valid_to', 'starts_at', 'ends_at', 'is_active', 'remarks'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return array_merge(parent::casts(), ['valid_from' => 'date', 'valid_to' => 'date', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'is_active' => 'boolean']);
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
     * Assignments in force: active and not ended.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeCurrent(Builder $query): Builder
    {
        return $query->where('is_active', true)->where(fn ($q) => $q->whereNull('valid_to')->orWhereDate('valid_to', '>=', today()));
    }
}
