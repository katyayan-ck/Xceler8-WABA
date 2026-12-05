<?php

namespace App\Models\Module\Booking;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Columns (live schema, declared for static analysis — DEC-131):
 *
 * @property mixed $id
 * @property mixed $name
 * @property mixed $mobile
 * @property mixed $email
 * @property mixed $pincode
 * @property mixed $dlocation
 * @property mixed $state
 * @property mixed $firm_name
 * @property mixed $firm_gst
 * @property mixed $alt_mobile
 * @property mixed $bank_name
 * @property mixed $account_number
 * @property mixed $ifsc
 * @property mixed $status
 * @property mixed $created_at
 * @property mixed $created_by
 * @property mixed $updated_at
 * @property mixed $updated_by
 * @property mixed $deleted_at
 * @property mixed $deleted_by
 */
class Dsa extends BaseModel implements HasMedia
{
    use InteractsWithMedia;
    use SoftDeletes;

    protected $table = 'xlr8_booking_dsa_master';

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
        $this->addMediaCollection('dsa-acc-proof')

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
