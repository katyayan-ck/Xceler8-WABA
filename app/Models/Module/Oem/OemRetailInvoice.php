<?php

declare(strict_types=1);

namespace App\Models\Module\Oem;

use App\Models\Traits\HasDataScope;
use App\Services\Sales\OemReports\Records\OemRetailInvoiceService;
use App\Support\Privacy\EncryptedIdentifier;

/**
 * Dealer-system retail invoices (Retail) (`xlr8_oem_retail_invoices`, DEC-265) — written only by `OemRetailInvoiceService`.
 */
class OemRetailInvoice extends OemRecord
{
    use HasDataScope;   // DEC-071: rows carry the branch code of their OEM dealer code

    public const TABLE_KEY = 'retail';

    protected string $entityService = OemRetailInvoiceService::class;

    protected $table = 'xlr8_oem_retail_invoices';

    /** DEC-216: Aadhaar and PAN are stored encrypted, with a blind index for exact look-ups. */
    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'aadhaar' => EncryptedIdentifier::class.':aadhaar,aadhaar_hash',
            'pan_number' => EncryptedIdentifier::class.':pan,pan_number_hash',
        ]);
    }
}
