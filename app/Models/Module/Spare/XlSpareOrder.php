<?php

namespace App\Models\Module\Spare;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Model of the table `xlr8_spare_order` (XlSpareOrder). */
class XlSpareOrder extends BaseModel
{
    use SoftDeletes;

    protected $table = 'xlr8_spare_order';

    protected $fillable = [];

    protected $guarded = ['id'];

    /** Scope "for part in store": `whereIn('part_id', $partIds) ->where('store_id', $storeId)`. */
    public function scopeForPartInStore($query, $partIds, $storeId)
    {
        return $query->whereIn('part_id', $partIds)
            ->where('store_id', $storeId);
    }
}
