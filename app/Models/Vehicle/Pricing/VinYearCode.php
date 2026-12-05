<?php

namespace App\Models\Vehicle\Pricing;

use App\Models\BaseModel;
use App\Services\Vehicle\Pricing\VinYearCodeService;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * VIN year code (DEC-342): the character a chassis number carries at `position` for vehicles of a financial year. The
 * current financial year's row decides Current VIN; earlier rows are the history (kept, made inactive).
 *
 * @property int $id
 * @property string $financial_year
 * @property int $position
 * @property string $year_char
 * @property string|null $remarks
 * @property bool $is_active
 */
class VinYearCode extends BaseModel implements Auditable
{
    use AuditableTrait;   // DEC-108: changes show in System → Audit log

    protected $table = 'xlr8_vehicle_vin_year_codes';

    protected string $entityService = VinYearCodeService::class;

    protected $fillable = ['financial_year', 'position', 'year_char', 'remarks', 'is_active'];

    protected function casts(): array
    {
        return array_merge(parent::casts(), ['is_active' => 'boolean', 'position' => 'integer']);
    }
}
