<?php

declare(strict_types=1);

namespace App\Models\Module\Oem\Service;

use App\Models\Module\Oem\OemRecord;
use App\Models\Traits\HasDataScope;
use App\Services\Sales\OemReports\Records\Service\SvcPendingRoService;

/**
 * Sarathi pending repair orders (PRO sheet) (`xlr8_oem_svc_pending_ros`, DEC-267) — written only by `SvcPendingRoService`.
 * One row per RO ID; `pendency_history` holds the pendency reasons / remarks it replaced (DEC-294).
 *
 * @property list<array{reason: ?string, remarks: ?string, recorded_at: ?string, replaced_at: string}>|null $pendency_history
 */
class SvcPendingRo extends OemRecord
{
    use HasDataScope;   // DEC-071: rows carry the branch / location of their dealer code or dealer-system location

    public const TABLE_KEY = 'svc_pending_ros';

    protected string $entityService = SvcPendingRoService::class;

    protected $table = 'xlr8_oem_svc_pending_ros';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return array_merge(parent::casts(), ['pendency_history' => 'array']);
    }
}
