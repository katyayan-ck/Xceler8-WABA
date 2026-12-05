<?php

namespace App\Models\Module\Insurance;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/** Model of the table `xlr8_booking_insurer` (Insurer). */
class Insurer extends BaseModel implements HasMedia
{
    use InteractsWithMedia;
    use SoftDeletes;

    protected $table = 'xlr8_booking_insurer';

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
        $this->addMediaCollection('policy_copy')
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
