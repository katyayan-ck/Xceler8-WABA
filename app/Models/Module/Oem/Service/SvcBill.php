<?php

declare(strict_types=1);

namespace App\Models\Module\Oem\Service;

use App\Models\Module\Oem\OemRecord;
use App\Models\Traits\HasDataScope;
use App\Services\Sales\OemReports\Records\Service\SvcBillService;

/**
 * Sarathi service bills (RO Billed sheet) (`xlr8_oem_svc_bills`, DEC-267) — written only by `SvcBillService`.
 */
class SvcBill extends OemRecord
{
    use HasDataScope;   // DEC-071: rows carry the branch / location of their dealer code or dealer-system location

    public const TABLE_KEY = 'svc_bills';

    protected string $entityService = SvcBillService::class;

    protected $table = 'xlr8_oem_svc_bills';
}
