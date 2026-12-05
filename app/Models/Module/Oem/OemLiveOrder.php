<?php

declare(strict_types=1);

namespace App\Models\Module\Oem;

use App\Models\Traits\HasDataScope;
use App\Services\Sales\OemReports\Records\OemLiveOrderService;

/**
 * OEM live sales orders (Live Orders PV / CV / BEV / LMM) (`xlr8_oem_live_orders`, DEC-265) — written only by `OemLiveOrderService`.
 */
class OemLiveOrder extends OemRecord
{
    use HasDataScope;   // DEC-071: rows carry the branch code of their OEM dealer code

    public const TABLE_KEY = 'live_orders';

    protected string $entityService = OemLiveOrderService::class;

    protected $table = 'xlr8_oem_live_orders';
}
