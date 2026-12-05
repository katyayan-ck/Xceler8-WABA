<?php

declare(strict_types=1);

namespace App\Models\Module\Oem;

use App\Services\Sales\OemReports\Records\OemCreditSegmentService;

/**
 * OEM credit segment master (MIS Report → Rules E–J) (`xlr8_oem_credit_segments`, DEC-265) — written only by `OemCreditSegmentService`.
 */
class OemCreditSegment extends OemRecord
{
    public const TABLE_KEY = 'credit_segments';

    protected string $entityService = OemCreditSegmentService::class;

    protected $table = 'xlr8_oem_credit_segments';
}
