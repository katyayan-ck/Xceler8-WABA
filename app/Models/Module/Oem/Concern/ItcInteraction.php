<?php

declare(strict_types=1);

namespace App\Models\Module\Oem\Concern;

use App\Models\Module\Oem\OemRecord;
use App\Models\Traits\HasDataScope;
use App\Services\Sales\OemReports\Records\Concern\ItcInteractionService;

/**
 * ITC customer interactions (Concern Data workbook, ITC sheet) (`xlr8_oem_sls_itc_interactions`, DEC-296) — written
 * only by `ItcInteractionService`. The sheet has no location column, so rows carry no branch / location.
 */
class ItcInteraction extends OemRecord
{
    use HasDataScope;   // DEC-071: scoped like the other concern tables (rows without a location are seen unscoped only)

    public const TABLE_KEY = 'sls_itc_interactions';

    protected string $entityService = ItcInteractionService::class;

    protected $table = 'xlr8_oem_sls_itc_interactions';
}
