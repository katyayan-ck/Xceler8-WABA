<?php

declare(strict_types=1);

namespace App\Models\Module\Oem\Service;

use App\Models\Module\Oem\OemRecord;
use App\Models\Traits\HasDataScope;
use App\Services\Sales\OemReports\Records\Service\SvcRoOpenService;

/**
 * Sarathi RO Open (repair orders opened) (`xlr8_oem_svc_ro_open`, DEC-267) — written only by `SvcRoOpenService`.
 * One row per Repair Order Number; `carryover_history` holds the carryover reasons / remarks it replaced (DEC-294).
 *
 * @property list<array{reason: ?string, remarks: ?string, recorded_at: ?string, replaced_at: string}>|null $carryover_history
 */
class SvcRoOpen extends OemRecord
{
    use HasDataScope;   // DEC-071: rows carry the branch / location of their dealer code or dealer-system location

    public const TABLE_KEY = 'svc_ro_open';

    protected string $entityService = SvcRoOpenService::class;

    protected $table = 'xlr8_oem_svc_ro_open';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return array_merge(parent::casts(), ['carryover_history' => 'array']);
    }
}
