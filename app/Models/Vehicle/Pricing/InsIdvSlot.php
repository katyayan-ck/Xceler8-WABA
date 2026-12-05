<?php

namespace App\Models\Vehicle\Pricing;

use App\Models\BaseModel;
use App\Services\Vehicle\Pricing\Rules\InsIdvSlotService;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property int $id
 * @property int $base_rule_id
 * @property int $year_no
 * @property string|null $idv_basis
 * @property string|null $idv_pct
 */
class InsIdvSlot extends BaseModel implements Auditable
{
    use AuditableTrait;   // DEC-108: changes show in System → Audit log

    protected $table = 'xlr8_vehicle_pricing_ins_idv_slots';

    /** Columns = the entity service's fields (DEC-050/056); the service owns their rules. */
    protected string $entityService = InsIdvSlotService::class;

    protected $fillable = [
        'base_rule_id',
        'year_no',
        'idv_basis',
        'idv_pct',
    ];

    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'year_no' => 'integer',
            'idv_pct' => 'decimal:3',
        ]);
    }

    /** The insurance base rule the slot belongs to. */
    public function baseRule(): BelongsTo
    {
        return $this->belongsTo(InsBaseRule::class, 'base_rule_id', 'id');
    }
}
