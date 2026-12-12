<?php

declare(strict_types=1);

namespace App\Models\Module\Oem\Service;

use App\Models\Module\Oem\OemRecord;
use App\Models\Traits\HasDataScope;
use App\Services\Sales\OemReports\Records\Service\SvcFscClaimService;

/**
 * Service Claim Data — the FSC Claim Status Report sheet (`xlr8_oem_svc_fsc_claims`, DEC-364) — written only by `SvcFscClaimService`. Data-scoped by the location of its Location Code (owner 08-12).
 */
class SvcFscClaim extends OemRecord
{
    use HasDataScope;   // DEC-071 / DEC-364: rows carry the branch / location of their Location Code

    public const TABLE_KEY = 'svc_fsc_claims';

    protected string $entityService = SvcFscClaimService::class;

    protected $table = 'xlr8_oem_svc_fsc_claims';
}
