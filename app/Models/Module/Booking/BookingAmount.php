<?php

namespace App\Models\Module\Booking;

use App\Models\BaseModel;
use App\Models\Traits\HasDataScope;
use App\Models\Traits\HasDocuments;
use App\Models\User;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Columns (live schema, declared for static analysis — DEC-131):
 *
 * @property mixed $id
 * @property mixed $bid
 * @property mixed $enq_id
 * @property mixed $date
 * @property mixed $type
 * @property mixed $type_number
 * @property mixed $jv_cat
 * @property mixed $account_of
 * @property mixed $mode
 * @property mixed $amount
 * @property mixed $trans_date
 * @property mixed $trans_no
 * @property mixed $instrument_no
 * @property mixed $bank
 * @property mixed $hypo
 * @property mixed $chassis_no
 * @property mixed $vh_rgn_no
 * @property mixed $otf_no
 * @property mixed $inv_no
 * @property mixed $location
 * @property mixed $name
 * @property mixed $care_of_type
 * @property mixed $care_of
 * @property mixed $address
 * @property mixed $mobile
 * @property mixed $alternate_mobile
 * @property mixed $used_model
 * @property mixed $used_rgn_no
 * @property mixed $from_dept
 * @property mixed $to_dept
 * @property mixed $exist_receipt_no
 * @property mixed $party_name
 * @property mixed $remarks
 * @property mixed $status
 * @property mixed $created_at
 * @property mixed $created_by
 * @property mixed $updated_at
 * @property mixed $updated_by
 * @property mixed $deleted_at
 * @property mixed $deleted_by
 *
 * Display-only attributes (not columns, never saved): set by the booking / OTF screens for grids and prints:
 * @property mixed $customer_name
 * @property mixed $mode_name
 * @property mixed $receipt_no
 */
class BookingAmount extends BaseModel implements HasMedia
{
    use HasDataScope;   // DEC-071: filtered by the signed-in user's data scope (config/data_scope.php)
    use HasDocuments;
    use InteractsWithMedia, SoftDeletes;

    /** Proof files live in Docs (DEC-069) and follow booking access: sls.bkng.vw, acc.rcpt.vw. */
    public function chatCanView(int $userId): bool
    {
        $user = User::query()->find($userId);

        return $user !== null && ($user->can('sls.bkng.vw') || $user->can('acc.rcpt.vw'));
    }

    protected $table = 'xlr8_booking_amount';

    protected $fillable = [];

    protected $guarded = ['id'];

    /** Media collections: `amount-proof`. */
    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('amount-proof')
            ->registerMediaConversions(function (Media $media) {
                $this->addMediaConversion('thumb250')
                    ->width(250)
                    ->height(250)
                    ->quality(70);
                $this->addMediaConversion('thumb100')
                    ->width(100)
                    ->height(100)
                    ->quality(70);
            });
    }

    /** belongsTo Booking (`bid → id`). */
    public function booking()
    {
        return $this->belongsTo(Booking::class, 'bid', 'id');
    }
}
