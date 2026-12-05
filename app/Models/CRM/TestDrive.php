<?php

namespace App\Models\CRM;

use App\Models\BaseModel;
use App\Models\Fleet\FleetTrip;
use App\Models\Traits\HasDataScope;
use App\Services\Sales\TestDrive\TestDriveService;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A test drive (`xlr8_crm_testdrive`), linked to its enquiry by enquiry number. Scoped through that enquiry (DEC-099).
 * DEC-207 (BT-112): a BaseModel like the other entities — the actor columns are stamped there (deleted_by too).
 *
 * Columns (live schema, declared for static analysis — DEC-131):
 *
 * @property mixed $id
 * @property mixed $test_drive_no
 * @property mixed $enquiry_no
 * @property mixed $fleet_trip_id DEC-142: the fleet trip it was taken on
 * @property mixed $td_location
 * @property mixed $tehsil
 * @property mixed $feedback_status PENDING / ANSWERED (DEC-142)
 * @property mixed $sc_code
 * @property mixed $sc_mile_id
 * @property mixed $stage
 * @property mixed $td_created_date
 * @property mixed $scheduled_td_start_time
 * @property mixed $scheduled_td_end_time
 * @property mixed $actual_td_start_time
 * @property mixed $actual_td_end_time
 * @property mixed $model
 * @property mixed $model_code
 * @property mixed $variant
 * @property mixed $variant_code
 * @property mixed $customer_name
 * @property mixed $customer_phone
 * @property mixed $is_active
 * @property mixed $created_by
 * @property mixed $updated_by
 * @property mixed $deleted_by
 * @property mixed $created_at
 * @property mixed $updated_at
 * @property mixed $deleted_at
 */
class TestDrive extends BaseModel
{
    use HasDataScope;

    protected $table = 'xlr8_crm_testdrive';

    /** Writes, rules and formats: TestDriveService (DEC-050). */
    protected string $entityService = TestDriveService::class;

    /** `is_active` is 1 active / 3 cancelled in the DMS — an integer, not BaseModel's boolean. */
    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
        'is_active' => 'integer',
    ];

    // Relationship to Enquiry
    /** The test drive's enquiry (by `enquiry_no`). */
    public function enquiry()
    {
        return $this->belongsTo(Enquiry::class, 'enquiry_no', 'enquiry_no');
    }

    /** @return BelongsTo<FleetTrip, $this> the fleet trip the drive was taken on (DEC-142), if any */
    public function fleetTrip(): BelongsTo
    {
        return $this->belongsTo(FleetTrip::class, 'fleet_trip_id');
    }
}
