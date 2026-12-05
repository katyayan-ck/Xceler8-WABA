<?php

declare(strict_types=1);

namespace App\Models\Module\Oem;

use App\Models\Traits\HasDataScope;
use App\Services\Sales\OemReports\Records\OemFundService;

/**
 * OEM funds and credit limits per dealer code and credit segment (Funds LMM / AD / BEV) (`xlr8_oem_funds`, DEC-265) — written only by `OemFundService`.
 */
class OemFund extends OemRecord
{
    use HasDataScope;   // DEC-071: rows carry the branch code of their OEM dealer code

    public const TABLE_KEY = 'funds';

    protected string $entityService = OemFundService::class;

    protected $table = 'xlr8_oem_funds';
}
