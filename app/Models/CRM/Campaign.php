<?php

namespace App\Models\CRM;

use App\Models\BaseModel;
use App\Models\Traits\HasDataScope;
use App\Models\User;
use App\Models\Vehicle\Segment;
use App\Models\Vehicle\VehicleModel;
use App\Services\Sales\Campaign\CampaignService;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A sales campaign (dates, model, budget); data-scoped (DEC-071).
 *
 * @property mixed $activity_code
 * @property mixed $branch_code
 * @property mixed $created_by
 * @property mixed $deleted_by
 * @property mixed $end_date
 * @property mixed $forever
 * @property mixed $location_code
 * @property mixed $segment_code
 * @property mixed $start_date
 * @property mixed $updated_by
 */
class Campaign extends BaseModel
{
    use HasDataScope;   // DEC-071: filtered by the signed-in user's data scope (config/data_scope.php)

    protected $table = 'xlr8_crm_campaigns';

    protected $fillable = [
        'name',
        'segment_code',
        'model_code',
        'activity_code',
        'start_date',
        'end_date',
        'branch_code',
        'location_code',
        'forever',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected $casts = [];

    /** Add the campaign's date casts to the inherited ones. */
    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->casts = array_merge($this->casts, [
            'start_date' => 'date',
            'end_date' => 'date',
        ]);
    }

    /** Writes, rules and formats: CampaignService (DEC-177). */
    protected string $entityService = CampaignService::class;

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */

    /** @return BelongsTo<Segment, $this> */
    public function segment(): BelongsTo
    {
        return $this->belongsTo(
            Segment::class,
            'segment_code',
            'code'
        );
    }

    /**
     * The campaign's vehicle model (by code).
     *
     * @return BelongsTo<VehicleModel, $this>
     */
    public function model(): BelongsTo
    {
        return $this->belongsTo(
            VehicleModel::class,
            'model_code',
            'code'
        );
    }

    /** The user who created the campaign. */
    public function createdBy()
    {
        return $this->belongsTo(
            User::class,
            'created_by'
        );
    }

    /** The user who last updated the campaign. */
    public function updatedBy()
    {
        return $this->belongsTo(
            User::class,
            'updated_by'
        );
    }

    /** The user who deleted the campaign. */
    public function deletedBy()
    {
        return $this->belongsTo(
            User::class,
            'deleted_by'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Accessors
    |--------------------------------------------------------------------------
    */

    /** The campaign segment's name, or null. */
    public function getSegmentNameAttribute()
    {
        return $this->segment?->name;
    }

    /** The campaign model's name, or null. */
    public function getModelNameAttribute()
    {
        return $this->model?->name;
    }
}
