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
 * @property mixed $trade_used
 * @property mixed $sale_type
 * @property mixed $permit
 * @property mixed $body_type
 * @property mixed $rgn_type
 * @property mixed $rgn_no_type
 * @property mixed $trc_no
 * @property mixed $trc_payment_no
 * @property mixed $trc_amount
 * @property mixed $trc_trans_date
 * @property mixed $app_no
 * @property mixed $tax_amount
 * @property mixed $tax_trans_date
 * @property mixed $tax_payment_bank_ref_no
 * @property mixed $dms_otf
 * @property mixed $chassis_no
 * @property mixed $hsrp_location
 * @property mixed $order_date
 * @property mixed $hsrp_front_lasercode
 * @property mixed $hsrp_rear_lasercode
 * @property mixed $prod_status
 * @property mixed $recieving_status
 * @property mixed $dispatch_date
 * @property mixed $order_delivery_date
 * @property mixed $affixation_date
 * @property mixed $pendat_id
 * @property mixed $purpose
 * @property mixed $vh_rgn_no
 * @property mixed $status
 * @property mixed $created_at
 * @property mixed $created_by
 * @property mixed $updated_at
 * @property mixed $updated_by
 * @property mixed $deleted_at
 * @property mixed $deleted_by
 */
class BookingRto extends BaseModel implements HasMedia
{
    use HasDataScope;   // DEC-071: filtered by the signed-in user's data scope (config/data_scope.php)
    use HasDocuments;
    use SoftDeletes;

    /** Proof files live in Docs (DEC-069) and follow booking access: sls.bkng.vw. */
    public function chatCanView(int $userId): bool
    {
        $user = User::query()->find($userId);

        return $user !== null && ($user->can('sls.bkng.vw'));
    }

    use InteractsWithMedia;

    protected $table = 'xlr8_booking_rto';

    /**
     * The attributes to be fillable from the model.
     *
     * A dirty hack to allow fields to be fillable by calling empty fillable array
     *
     * @var list<string>
     */
    protected $fillable = [];

    protected $guarded = ['id'];

    /** The media collections (document copies) and their 250px / 100px thumbnails. */
    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('trc_copy')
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

        $this->addMediaCollection('tax_receipt_copy')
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
}
