<?php

namespace App\Models\Module\Spare;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Model of the table `xlr8_spare_req_details` (XlSpareRequestDetail). */
class XlSpareRequestDetail extends BaseModel
{
    use SoftDeletes;

    protected $table = 'xlr8_spare_req_details';

    protected $fillable = [];

    protected $guarded = ['id'];

    /** belongsTo XlSpareRequest (`spare_req_id`). */
    public function spareRequest()
    {
        return $this->belongsTo(XlSpareRequest::class, 'spare_req_id');
    }

    /** belongsTo XlSpareMaster (`part_id`). */
    public function partMaster()
    {
        return $this->belongsTo(XlSpareMaster::class, 'part_id');
    }

    /** Scope "active": `whereNull('deleted_at')->where('status', '!=', 2)`. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('deleted_at')->where('status', '!=', 2);
    }

    /** Scope "filter by search": `whereHas('partMaster', function ($q) use ($searchValue) { $q->where('part_no', 'like', '%'.$searchValue.'%') -`. */
    public function scopeFilterBySearch($query, $searchValue)
    {
        if ($searchValue) {
            $query->whereHas('partMaster', function ($q) use ($searchValue) {
                $q->where('part_no', 'like', '%'.$searchValue.'%')
                    ->orWhere('name', 'like', '%'.$searchValue.'%');
            });
        }

        return $query;
    }

    /** Scope "filter by category": `whereHas('partMaster', function ($q) use ($partCategory) { $q->where('category_id', $partCategory)`. */
    public function scopeFilterByCategory($query, $partCategory)
    {
        if ($partCategory) {
            $query->whereHas('partMaster', function ($q) use ($partCategory) {
                $q->where('category_id', $partCategory);
            });
        }

        return $query;
    }

    /** Scope "filter by division": `whereHas('partMaster', function ($q) use ($productDivision) { $q->where('division_id', $productDivision)`. */
    public function scopeFilterByDivision($query, $productDivision)
    {
        if ($productDivision) {
            $query->whereHas('partMaster', function ($q) use ($productDivision) {
                $q->where('division_id', $productDivision);
            });
        }

        return $query;
    }
}
