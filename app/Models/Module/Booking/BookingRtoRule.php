<?php

namespace App\Models\Module\Booking;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Model of the table `xlr8_booking_rto_rule` (BookingRtoRule).
 *
 * @property int $id
 * @property string|null $pending_at
 * @property string|null $rgn_no
 * @property int|string|null $status
 */
class BookingRtoRule extends BaseModel
{
    use SoftDeletes;

    protected $table = 'xlr8_booking_rto_rule';

    /**
     * The attributes to be fillable from the model.
     *
     * A dirty hack to allow fields to be fillable by calling empty fillable array
     *
     * @var list<string>
     */
    protected $fillable = [];

    protected $guarded = ['id'];
}
