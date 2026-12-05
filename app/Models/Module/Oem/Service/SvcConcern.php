<?php

declare(strict_types=1);

namespace App\Models\Module\Oem\Service;

use App\Models\Module\Oem\OemRecord;
use App\Models\Traits\HasDataScope;
use App\Services\Sales\OemReports\Records\Service\SvcConcernService;

/**
 * Sarathi customer concerns (Concerns sheet) (`xlr8_oem_svc_concerns`, DEC-294) — written only by `SvcConcernService`.
 */
class SvcConcern extends OemRecord
{
    use HasDataScope;   // DEC-071: rows carry the branch / location of their dealer-system location

    public const TABLE_KEY = 'svc_concerns';

    protected string $entityService = SvcConcernService::class;

    protected $table = 'xlr8_oem_svc_concerns';
}
