<?php

declare(strict_types=1);

namespace App\Models\Module\Oem\Service;

use App\Models\Module\Oem\OemRecord;
use App\Models\Traits\HasDataScope;
use App\Services\Sales\OemReports\Records\Service\SvcPartReturnService;

/**
 * Sarathi part return register (PRR sheet) (`xlr8_oem_svc_part_returns`, DEC-267) — written only by `SvcPartReturnService`.
 */
class SvcPartReturn extends OemRecord
{
    use HasDataScope;   // DEC-071: rows carry the branch / location of their dealer code or dealer-system location

    public const TABLE_KEY = 'svc_part_returns';

    protected string $entityService = SvcPartReturnService::class;

    protected $table = 'xlr8_oem_svc_part_returns';
}
