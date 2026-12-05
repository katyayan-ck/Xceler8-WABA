<?php

declare(strict_types=1);

namespace App\Models\Module\Oem;

use App\Services\Sales\OemReports\Records\OemDealerCodeService;

/**
 * OEM dealer code → branch and channel (MIS Report → Rules A–C) (`xlr8_oem_dealer_codes`, DEC-265) — written only by `OemDealerCodeService`.
 */
class OemDealerCode extends OemRecord
{
    public const TABLE_KEY = 'dealer_codes';

    protected string $entityService = OemDealerCodeService::class;

    protected $table = 'xlr8_oem_dealer_codes';
}
