<?php

declare(strict_types=1);

namespace App\Models\Module\Oem\Service;

use App\Models\Module\Oem\OemRecord;
use App\Models\Traits\HasDataScope;
use App\Services\Sales\OemReports\Records\Service\SvcWapFeedbackService;

/**
 * Sarathi WAP feedback after RO opening / closing (WAO / WAC sheets, one table with `source`) (`xlr8_oem_svc_wap_feedback`, DEC-267) — written only by `SvcWapFeedbackService`.
 */
class SvcWapFeedback extends OemRecord
{
    use HasDataScope;   // DEC-071: rows carry the branch / location of their dealer code or dealer-system location

    public const TABLE_KEY = 'svc_wap_feedback';

    protected string $entityService = SvcWapFeedbackService::class;

    protected $table = 'xlr8_oem_svc_wap_feedback';
}
