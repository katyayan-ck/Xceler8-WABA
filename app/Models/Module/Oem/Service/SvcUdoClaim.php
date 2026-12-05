<?php

declare(strict_types=1);

namespace App\Models\Module\Oem\Service;

use App\Models\Module\Oem\OemRecord;
use App\Services\Sales\OemReports\Records\Service\SvcUdoClaimService;

/**
 * Udo free-service claims — the Udo Free Service Claim sheet (`xlr8_oem_svc_udo_claims`, DEC-349) — written only by
 * `SvcUdoClaimService`. No data scope of its own: the sheet carries no location; screens read it by RO number for the RO
 * Open rows the user may see.
 */
class SvcUdoClaim extends OemRecord
{
    public const TABLE_KEY = 'svc_udo_claims';

    protected string $entityService = SvcUdoClaimService::class;

    protected $table = 'xlr8_oem_svc_udo_claims';
}
