<?php

namespace App\Models\Module\Spare;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Model of the table `xlr8_spare_stock` (XlSpareStock). */
class XlSpareStock extends BaseModel
{
    use SoftDeletes;

    protected $table = 'xlr8_spare_stock';

    protected $fillable = [];

    protected $guarded = ['id'];

    /** Scope "for parts in stores": `whereIn('part_id', $partIds) ->whereIn('store_id', $storeIds)`. */
    public function scopeForPartsInStores($query, $partIds, $storeIds)
    {
        return $query->whereIn('part_id', $partIds)
            ->whereIn('store_id', $storeIds);
    }
}
