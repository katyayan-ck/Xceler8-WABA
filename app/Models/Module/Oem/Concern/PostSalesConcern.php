<?php

declare(strict_types=1);

namespace App\Models\Module\Oem\Concern;

use App\Models\Module\Oem\OemRecord;
use App\Models\Traits\HasDataScope;
use App\Services\Sales\OemReports\Records\Concern\PostSalesConcernService;

/**
 * Post-sales customer concerns (Concern Data workbook, Post Sales sheet) (`xlr8_oem_sls_post_concerns`, DEC-296) —
 * written only by `PostSalesConcernService`.
 */
class PostSalesConcern extends OemRecord
{
    use HasDataScope;   // DEC-071: rows carry the branch / location of their Location Name (synonyms first)

    public const TABLE_KEY = 'sls_post_concerns';

    protected string $entityService = PostSalesConcernService::class;

    protected $table = 'xlr8_oem_sls_post_concerns';
}
