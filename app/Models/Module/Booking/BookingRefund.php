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
 * Model of the table `xlr8_booking_refund` (BookingRefund).
 *
 * @property mixed $account_number
 * @property mixed $account_type
 * @property mixed $amount
 * @property mixed $bank_name
 * @property mixed $branch_name
 * @property mixed $details
 * @property mixed $holder_name
 * @property mixed $ifsc_code
 * @property mixed $mode
 * @property mixed $ref_by
 * @property mixed $ref_date
 * @property mixed $remark
 * @property mixed $req_date
 * @property mixed $transaction_details
 */
class BookingRefund extends BaseModel implements HasMedia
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

    protected $table = 'xlr8_booking_refund';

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
        $this->addMediaCollection('acc-proof')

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

        $this->addMediaCollection('pay-proof')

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
