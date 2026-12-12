<?php

declare(strict_types=1);

namespace App\Models\Module\Oem\Service;

use App\Models\Module\Oem\OemRecord;
use App\Models\Traits\HasDataScope;
use App\Services\Sales\OemReports\Records\Service\SvcClaimLineService;

/**
 * Service Claim Data — the Claimed Unclaimed Report sheet (`xlr8_oem_svc_claim_lines`, DEC-364) — written only by `SvcClaimLineService`. Data-scoped by the location of its Location Code (owner 08-12).
 */
class SvcClaimLine extends OemRecord
{
    use HasDataScope;   // DEC-071 / DEC-364: rows carry the branch / location of their Location Code

    public const TABLE_KEY = 'svc_claim_lines';

    protected string $entityService = SvcClaimLineService::class;

    protected $table = 'xlr8_oem_svc_claim_lines';
}
