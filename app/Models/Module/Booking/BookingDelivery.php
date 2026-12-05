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

/** Model of the table `xlr8_booking_delivered` (BookingDelivery). */
class BookingDelivery extends BaseModel implements HasMedia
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

    protected $table = 'xlr8_booking_delivered';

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
        $collections = [
            'delivery_ceremony_with_customer',
            'bonnet',
            'windshield_glass',
            'vehicle_driver_side',
            'vehicle_co_driver_side',
            'vehicle_rear_side',
            'tire_front_driver_side',
            'tire_front_co_driver_side',
            'tire_rear_driver_side',
            'tire_rear_co_driver_side',
            'stepney',
            'foot_rest_driver_side',
            'foot_rest_co_driver_side',
            'tool_kit',
            'vehicle_chassis_no_photo',
            'chassis_no_screenshot_invoice',
            'chassis_no_screenshot_insurance',
        ];
        foreach ($collections as $collection) {
            $this->addMediaCollection($collection)
                ->singleFile()
                ->registerMediaConversions(function (?Media $media = null) {
                    $this->addMediaConversion('thumb250')
                        ->width(250)
                        ->height(250);
                    $this->addMediaConversion('thumb100')
                        ->width(100)
                        ->height(100);
                });
        }
    }
}
