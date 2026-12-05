<?php

namespace App\Models\Module\Spare;

use App\Models\BaseModel;

/** Model of the table `xlr8_spare_master` (XlSpareMaster). */
class XlSpareMaster extends BaseModel
{
    protected $table = 'xlr8_spare_master';

    protected $fillable = [
        'part_no',
        'name',
        'category_id',
        'division_id',
        'order_price',
        'sale_price',
        'order_qty',

    ];

    /** belongsTo EnumMaster (`category_id`). */
    public function category()
    {
        return $this->belongsTo(EnumMaster::class, 'category_id');
    }

    /** belongsTo EnumMaster (`division_id`). */
    public function division()
    {
        return $this->belongsTo(EnumMaster::class, 'division_id');
    }

    /** hasMany XlSpareStock (`part_id`). */
    public function stocks()
    {
        return $this->hasMany(XlSpareStock::class, 'part_id');
    }

    /** hasMany XlSpareOrder (`part_id`). */
    public function orders()
    {
        return $this->hasMany(XlSpareOrder::class, 'part_id');
    }

    /** hasMany XlSpareConsumed (`part_id`). */
    public function consumptions()
    {
        return $this->hasMany(XlSpareConsumed::class, 'part_id');
    }

    /** Scope "filter by search": `where('part_no', 'like', '%'.$searchValue.'%') ->orWhere('name', 'like', '%'.$searchValue.'%')`. */
    public function scopeFilterBySearch($query, $searchValue)
    {
        if ($searchValue) {
            $query->where('part_no', 'like', '%'.$searchValue.'%')
                ->orWhere('name', 'like', '%'.$searchValue.'%');
        }

        return $query;
    }

    /** Scope "filter by category": `where('category_id', $partCategory)`. */
    public function scopeFilterByCategory($query, $partCategory)
    {
        if ($partCategory) {
            $query->where('category_id', $partCategory);
        }

        return $query;
    }

    /** Scope "filter by division": `where('division_id', $productDivision)`. */
    public function scopeFilterByDivision($query, $productDivision)
    {
        if ($productDivision) {
            $query->where('division_id', $productDivision);
        }

        return $query;
    }
}
