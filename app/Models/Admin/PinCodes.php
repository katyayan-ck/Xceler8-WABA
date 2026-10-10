<?php

namespace App\Models\Admin;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Model;

/** Indian pincode / post-office hierarchy (post office → district → state → country), for address look-ups. */
class PinCodes extends BaseModel
{
    /**
     * The database table used by the model.
     *
     * @var string
     */
    protected $table = 'bmpl_pincodes';

    /**
     * The attributes to be fillable from the model.
     *
     * A dirty hack to allow fields to be fillable by calling empty fillable array
     *
     * @var array
     */
    protected $fillable = [];

    protected $guarded = ['id'];

    /**
     * The attributes excluded from the model's JSON form.
     *
     * @var array
     */
    public function parentLocation()
    {
        return $this->belongsTo(PinCodes::class, 'parent', 'id');
    }

    /** The places one level below this one (by `parent`). */
    public function childLocations()
    {
        return $this->hasMany(PinCodes::class, 'parent', 'id');
    }
}
