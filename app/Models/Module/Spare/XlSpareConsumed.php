<?php

namespace App\Models\Module\Spare;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Model of the table `xlr8_spare_consumption` (XlSpareConsumed). */
class XlSpareConsumed extends BaseModel
{
    use SoftDeletes;

    protected $table = 'xlr8_spare_consumption';

    protected $fillable = [];

    protected $guarded = ['id'];

    /** belongsTo XlSpareMaster (`part_id`). */
    public function partMaster()
    {
        return $this->belongsTo(XlSpareMaster::class, 'part_id');
    }

    /** Scope "between dates": `whereBetween('doc_date', [$startDate, $endDate])`. */
    public function scopeBetweenDates($query, $startDate, $endDate)
    {
        return $query->whereBetween('doc_date', [$startDate, $endDate]);
    }

    /** Scope "for stores": `whereIn('store_id', $storeIds)`. */
    public function scopeForStores($query, $storeIds)
    {
        return $query->whereIn('store_id', $storeIds);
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
