<?php

namespace App\Models\CRM;

use App\Models\BaseModel;
use App\Models\Traits\HasDataScope;
use App\Models\User;
use App\Models\Vehicle\Segment;
use App\Models\Vehicle\VehicleModel;
use Illuminate\Support\Facades\Cache;

/** A sales campaign (dates, model, budget); data-scoped (DEC-071). */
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

    protected array $columnTransformations = [
        'name' => 'trim|ucwords',
        'segment_code' => 'uppercase|trim',
        'model_code' => 'uppercase|trim',
        'activity_code' => 'uppercase|trim',
        'branch_code' => 'uppercase|trim',
        'location_code' => 'uppercase|trim',
    ];

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */

    public function segment()
    {
        return $this->belongsTo(
            Segment::class,
            'segment_code',
            'code'
        );
    }

    /** The campaign's vehicle model (by code). */
    public function model()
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

    public function getSegmentNameAttribute()
    {
        return $this->segment?->name;
    }

    /** The campaign model's name, or null. */
    public function getModelNameAttribute()
    {
        return $this->model?->name;
    }

    /*
    |--------------------------------------------------------------------------
    | Cache Helpers
    |--------------------------------------------------------------------------
    */

    public static function clearCache(): void
    {
        Cache::forget('crm_campaigns');
    }
}
