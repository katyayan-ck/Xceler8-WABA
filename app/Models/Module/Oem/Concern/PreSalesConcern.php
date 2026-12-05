<?php

declare(strict_types=1);

namespace App\Models\Module\Oem\Concern;

use App\Models\Module\Oem\OemRecord;
use App\Models\Traits\HasDataScope;
use App\Services\Sales\OemReports\Records\Concern\PreSalesConcernService;

/**
 * Pre-sales customer concerns (Concern Data workbook, Pre Sales sheet) (`xlr8_oem_sls_pre_concerns`, DEC-296) — written
 * only by `PreSalesConcernService`.
 */
class PreSalesConcern extends OemRecord
{
    use HasDataScope;   // DEC-071: rows carry the branch / location of their Location (synonyms first)

    public const TABLE_KEY = 'sls_pre_concerns';

    protected string $entityService = PreSalesConcernService::class;

    protected $table = 'xlr8_oem_sls_pre_concerns';
}
