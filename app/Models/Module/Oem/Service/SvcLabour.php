<?php

declare(strict_types=1);

namespace App\Models\Module\Oem\Service;

use App\Models\Module\Oem\OemRecord;
use App\Models\Traits\HasDataScope;
use App\Services\Sales\OemReports\Records\Service\SvcLabourService;

/**
 * Sarathi labour lines (Lab sheet) (`xlr8_oem_svc_labour`, DEC-267) — written only by `SvcLabourService`.
 */
class SvcLabour extends OemRecord
{
    use HasDataScope;   // DEC-071: rows carry the branch / location of their dealer code or dealer-system location

    public const TABLE_KEY = 'svc_labour';

    protected string $entityService = SvcLabourService::class;

    protected $table = 'xlr8_oem_svc_labour';
}
