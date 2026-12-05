<?php

namespace App\Models\Module\Finance;

use App\Models\BaseModel;
use App\Models\Module\Booking\Booking;
use App\Models\Traits\HasDataScope;
use App\Models\Traits\HasDocuments;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Columns (live schema, declared for static analysis — DEC-131):
 *
 * @property mixed $id
 * @property mixed $enq_no
 * @property mixed $bid
 * @property mixed $vh_id
 * @property mixed $fin_mode
 * @property mixed $financier
 * @property mixed $loan_status
 * @property mixed $verification_status
 * @property mixed $case_status
 * @property mixed $case_lost_reason
 * @property mixed $instrument_type
 * @property mixed $instrument_ref_no
 * @property mixed $loan_amount
 * @property mixed $margin
 * @property mixed $file_charge
 * @property mixed $subvention_amount
 * @property mixed $fin_loan_amount
 * @property mixed $payout_category
 * @property mixed $nopayout_reason
 * @property mixed $expected_payout_pct
 * @property mixed $gst_included
 * @property mixed $inv1_no
 * @property mixed $inv1_name
 * @property mixed $inv1_prov_gst
 * @property mixed $inv2_no
 * @property mixed $inv2_name
 * @property mixed $inv2_prov_gst
 * @property mixed $consideration_no_gst
 * @property mixed $difference
 * @property mixed $status
 * @property mixed $created_at
 * @property mixed $created_by
 * @property mixed $updated_at
 * @property mixed $updated_by
 * @property mixed $deleted_at
 * @property mixed $deleted_by
 */
class BookingFinance extends BaseModel implements HasMedia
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

    protected $table = 'xlr8_booking_finance';

    protected $fillable = [];

    protected $guarded = ['id'];

    /**
     * belongsTo Booking (`bid → id`).
     *
     * @return BelongsTo<Booking, $this>
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'bid', 'id');   // BUG-193
    }

    /** Get verified counts. */
    public static function getVerifiedCounts($type, $timeFrame = null)
    {
        $query = self::where('verification_status', 1)->where('status', 2)
            ->whereHas('booking', function ($q) use ($type, $timeFrame) {
                $q->where('finance', $type)->whereNull('deleted_at');
                if ($timeFrame === 'mtd') {
                    $q->where('booking_date', '>=', now()->subDays(30));
                } elseif ($timeFrame === 'ytd') {
                    $q->where('booking_date', '>=', now()->subDays(365));
                }
            });

        return $query->count();
    }

    /** Get pending counts. */
    public static function getPendingCounts($type)
    {
        return self::whereIn('verification_status', [0, null])
            ->whereHas('booking', function ($q) use ($type) {
                $q->where('finance', $type)->whereNull('deleted_at');
            })->count();
    }

    /** Media collections: `instrument_proof`. */
    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('instrument_proof')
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
