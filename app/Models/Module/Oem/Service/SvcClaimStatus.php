<?php

declare(strict_types=1);

namespace App\Models\Module\Oem\Service;

use App\Models\Module\Oem\OemRecord;
use App\Models\Traits\HasDataScope;
use App\Services\Sales\OemReports\Records\Service\SvcClaimStatusService;

/**
 * Service Claim Data — the Claim Status Report sheet (`xlr8_oem_svc_claim_statuses`, DEC-364) — written only by `SvcClaimStatusService`. Data-scoped by the location of its Location Code (owner 08-12).
 */
class SvcClaimStatus extends OemRecord
{
    use HasDataScope;   // DEC-071 / DEC-364: rows carry the branch / location of their Location Code

    public const TABLE_KEY = 'svc_claim_statuses';

    protected string $entityService = SvcClaimStatusService::class;

    protected $table = 'xlr8_oem_svc_claim_statuses';
}
