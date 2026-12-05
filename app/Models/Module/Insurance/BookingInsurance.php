<?php

namespace App\Models\Module\Insurance;

use App\Models\BaseModel;
use App\Models\Traits\HasDataScope;
use App\Models\Traits\HasDocuments;
use App\Models\User;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Model of the table `xlr8_booking_insurance` (BookingInsurance).
 *
 * @property mixed $insurer
 * @property mixed $pol_date
 * @property mixed $pol_no
 * @property mixed $pol_type
 * @property mixed $policy_type
 * @property mixed $source
 */
class BookingInsurance extends BaseModel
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

    protected $table = 'xlr8_booking_insurance';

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
