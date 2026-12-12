<?php

declare(strict_types=1);

namespace App\Models\Module\Oem\Service;

use App\Models\Module\Oem\OemRecord;
use App\Models\Traits\HasDataScope;
use App\Services\Sales\OemReports\Records\Service\SvcWarrantyClaimService;

/**
 * Service Claim Data — the Warranty Claim Detailed Report sheet (`xlr8_oem_svc_warranty_claims`, DEC-364) — written only by `SvcWarrantyClaimService`. Data-scoped by the location of its Location Code (owner 08-12).
 */
class SvcWarrantyClaim extends OemRecord
{
    use HasDataScope;   // DEC-071 / DEC-364: rows carry the branch / location of their Location Code

    public const TABLE_KEY = 'svc_warranty_claims';

    protected string $entityService = SvcWarrantyClaimService::class;

    protected $table = 'xlr8_oem_svc_warranty_claims';
}
