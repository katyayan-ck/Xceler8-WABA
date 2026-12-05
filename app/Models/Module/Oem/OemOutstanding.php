<?php

declare(strict_types=1);

namespace App\Models\Module\Oem;

use App\Models\Traits\HasDataScope;
use App\Services\Sales\OemReports\Records\OemOutstandingService;

/**
 * OEM outstanding by ageing bucket (Spares / Accessories OS AD) (`xlr8_oem_outstanding`, DEC-265) — written only by `OemOutstandingService`.
 */
class OemOutstanding extends OemRecord
{
    use HasDataScope;   // DEC-071: rows carry the branch code of their OEM dealer code

    public const TABLE_KEY = 'outstanding';

    protected string $entityService = OemOutstandingService::class;

    protected $table = 'xlr8_oem_outstanding';
}
