<?php

declare(strict_types=1);

namespace App\Models\Module\Oem;

use App\Models\Traits\HasDataScope;
use App\Services\Sales\OemReports\Records\OemClaimService;

/**
 * OEM claims (Exchange / Corporate / Loyalty / ORC / Online GST / CSD) (`xlr8_oem_claims`, DEC-265) — written only by `OemClaimService`.
 */
class OemClaim extends OemRecord
{
    use HasDataScope;   // DEC-071: rows carry the branch code of their OEM dealer code

    public const TABLE_KEY = 'claims';

    protected string $entityService = OemClaimService::class;

    protected $table = 'xlr8_oem_claims';
}
