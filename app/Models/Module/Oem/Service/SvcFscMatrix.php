<?php

declare(strict_types=1);

namespace App\Models\Module\Oem\Service;

use App\Models\Module\Oem\OemRecord;
use App\Services\Sales\OemReports\Records\Service\SvcFscMatrixService;

/**
 * Free-service amounts per model — the FSC AMT MATRIX sheet (`xlr8_oem_svc_fsc_matrix`, DEC-349) — written only by
 * `SvcFscMatrixService`. No data scope of its own (a rate table without a location); the RO Wise Detail Screen reads its
 * LABOUR FS from it by the RO's model and service type.
 */
class SvcFscMatrix extends OemRecord
{
    public const TABLE_KEY = 'svc_fsc_matrix';

    protected string $entityService = SvcFscMatrixService::class;

    protected $table = 'xlr8_oem_svc_fsc_matrix';
}
