<?php

namespace App\Models\Vehicle\Pricing;

use App\Models\BaseModel;
use App\Services\Vehicle\Pricing\Rules\TcsConfigService;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * TCS on vehicle sales: charged when ex-showroom reaches limit_amount, at rate_pct % (DEC-080).
 *
 * @property int $id
 * @property string $limit_amount
 * @property string $rate_pct
 * @property bool $is_active
 */
class TcsConfig extends BaseModel implements Auditable
{
    use AuditableTrait;   // DEC-108: changes show in System → Audit log

    protected $table = 'xlr8_vehicle_pricing_tcs_config';

    /** Columns = the entity service's fields (DEC-050/056); the service owns their rules. */
    protected string $entityService = TcsConfigService::class;

    protected $fillable = [
        'limit_amount',
        'rate_pct',
        'is_active',
    ];

    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'limit_amount' => 'decimal:2',
            'rate_pct' => 'decimal:2',
            'is_active' => 'boolean',
        ]);
    }

    /** The TCS configuration in effect now. */
    public static function current(): self
    {
        return self::query()
            ->where('is_active', true)
            ->orderByDesc('id')
            ->first()
            ?? new self([
                'limit_amount' => 1000000.00,
                'rate_pct' => 1.00,
                'is_active' => true,
            ]);
    }
}
