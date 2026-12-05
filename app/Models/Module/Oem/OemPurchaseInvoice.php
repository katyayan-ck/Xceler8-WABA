<?php

declare(strict_types=1);

namespace App\Models\Module\Oem;

use App\Models\Traits\HasDataScope;
use App\Services\Sales\OemReports\Records\OemPurchaseInvoiceService;

/**
 * OEM purchase invoices to the dealer (Billing) (`xlr8_oem_purchase_invoices`, DEC-265) — written only by `OemPurchaseInvoiceService`.
 */
class OemPurchaseInvoice extends OemRecord
{
    use HasDataScope;   // DEC-071: rows carry the branch code of their OEM dealer code

    public const TABLE_KEY = 'purchase';

    protected string $entityService = OemPurchaseInvoiceService::class;

    protected $table = 'xlr8_oem_purchase_invoices';
}
