<?php

declare(strict_types=1);

namespace App\Models\Module\Oem\Service;

use App\Models\Module\Oem\OemRecord;
use App\Services\Sales\OemReports\Records\Service\SvcClaimRuleService;

/**
 * Service Claim Data — the Index (claim rules) sheet (`xlr8_oem_svc_claim_rules`, DEC-364) — written only by `SvcClaimRuleService`. No data scope: the rules apply to every location.
 */
class SvcClaimRule extends OemRecord
{
    public const TABLE_KEY = 'svc_claim_rules';

    protected string $entityService = SvcClaimRuleService::class;

    protected $table = 'xlr8_oem_svc_claim_rules';
}
