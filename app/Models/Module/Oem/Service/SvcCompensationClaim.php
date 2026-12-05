<?php

declare(strict_types=1);

namespace App\Models\Module\Oem\Service;

use App\Models\Module\Oem\OemRecord;
use App\Services\Sales\OemReports\Records\Service\SvcCompensationClaimService;

/**
 * Compensation claims — the Compensation claim sheet (`xlr8_oem_svc_compensation_claims`, DEC-349) — written only by
 * `SvcCompensationClaimService`. No data scope of its own: the RO Wise Detail Screen reads its RTGS Amt. / REMARKS by RO
 * number for the RO Open rows the user may see.
 */
class SvcCompensationClaim extends OemRecord
{
    public const TABLE_KEY = 'svc_compensation_claims';

    protected string $entityService = SvcCompensationClaimService::class;

    protected $table = 'xlr8_oem_svc_compensation_claims';
}
