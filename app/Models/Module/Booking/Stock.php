<?php

namespace App\Models\Module\Booking;

use App\Models\BaseModel;
use App\Services\Sales\Booking\Records\StockRecordService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Model of the table `xlr8_booking_stock_master` (Stock).
 *
 * @property mixed $chassis_no
 * @property mixed $model_code
 * @property mixed $vin
 * @property int $status
 */
class Stock extends BaseModel
{
    use SoftDeletes;

    protected $table = 'xlr8_booking_stock_master';

    /** DEC-265: the one write path (the OEM Stock sheet import). */
    protected string $entityService = StockRecordService::class;

    // Not data-scoped yet (DEC-071): the booking screens read stock by chassis for every user. DEC-265 added
    // `location_code` / `branch_code` (filled by the Stock import), so the model can be listed in config/data_scope.php
    // once the booking look-ups are checked with scoped users.

    /**
     * The attributes to be fillable from the model.
     *
     * A dirty hack to allow fields to be fillable by calling empty fillable array
     *
     * @var list<string>
     */
    protected $fillable = [];

    protected $guarded = ['id'];

    /** BUG-328: `status` is an integer — 1 = in stock (the Stock import's default, the dashboard's count). */
    public const STATUS_IN_STOCK = 1;

    /** Vehicles in stock (`status` 1). */
    public function scopeInStock(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_IN_STOCK);
    }
}
