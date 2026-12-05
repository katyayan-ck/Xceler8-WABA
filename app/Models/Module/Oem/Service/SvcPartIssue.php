<?php

declare(strict_types=1);

namespace App\Models\Module\Oem\Service;

use App\Models\Module\Oem\OemRecord;
use App\Models\Traits\HasDataScope;
use App\Services\Sales\OemReports\Records\Service\SvcPartIssueService;

/**
 * Sarathi part issue register (PIR sheet) (`xlr8_oem_svc_part_issues`, DEC-267) — written only by `SvcPartIssueService`.
 */
class SvcPartIssue extends OemRecord
{
    use HasDataScope;   // DEC-071: rows carry the branch / location of their dealer code or dealer-system location

    public const TABLE_KEY = 'svc_part_issues';

    protected string $entityService = SvcPartIssueService::class;

    protected $table = 'xlr8_oem_svc_part_issues';
}
