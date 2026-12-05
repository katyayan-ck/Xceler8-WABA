<?php

declare(strict_types=1);

namespace App\Models\Vehicle\Pricing;

use App\Models\BaseModel;
use App\Services\Vehicle\Pricing\Rules\InsRotationService;

/**
 * A user's place in the insurance round robin of one model + insurance permit (DEC-255): the default company the user
 * was last given on a new quotation. Written only by `InsRotationService`.
 *
 * @property int $id
 * @property int $user_id
 * @property string $model_code
 * @property string $permit
 * @property string $last_company
 */
class InsRotation extends BaseModel
{
    protected $table = 'xlr8_vehicle_pricing_ins_rotation';

    /** Columns = the entity service's fields (DEC-050); the service owns their rules. */
    protected string $entityService = InsRotationService::class;

    protected $fillable = [
        'user_id',
        'model_code',
        'permit',
        'last_company',
    ];
}
