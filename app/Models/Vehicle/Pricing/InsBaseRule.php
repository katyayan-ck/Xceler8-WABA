<?php

namespace App\Models\Vehicle\Pricing;

use App\Models\BaseModel;
use App\Services\Vehicle\Pricing\Rules\InsBaseRuleService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property int $id
 * @property int|null $import_session_id
 * @property string|null $company
 * @property string|null $plan
 * @property int|null $od_years
 * @property int|null $tp_years
 * @property string $permit
 * @property string|null $model_code DEC-254: blank = every model
 * @property string|null $fuel_type
 * @property int|null $wheels
 * @property string|null $seating
 * @property string|null $cc_range
 * @property string|null $gvw_range
 * @property string $od_factor
 * @property string $od_surcharge
 * @property string|null $od_discount_rate DEC-254: OD discount %, blank = the setting
 * @property string $tp_basic
 * @property string $tp_per_passenger
 * @property string $tp_legal_driver
 * @property string $tp_non_fare_passenger
 * @property string $tp_bi_fuel_kit
 * @property string $tp_pa_owner
 * @property array<string, float|string>|null $heads
 * @property Carbon|null $wef_date
 * @property Carbon|null $expired_on
 * @property bool $is_active
 */
class InsBaseRule extends BaseModel implements Auditable
{
    use AuditableTrait;   // DEC-108: changes show in System → Audit log

    protected $table = 'xlr8_vehicle_pricing_ins_base_rules';

    /** Columns = the entity service's fields (DEC-050/056); the service owns their rules. */
    protected string $entityService = InsBaseRuleService::class;

    protected $fillable = [
        'import_session_id',
        'company',
        'plan',
        'od_years',
        'tp_years',
        'permit',
        'model_code',
        'fuel_type',
        'wheels',
        'seating',
        'cc_range',
        'gvw_range',
        'od_factor',
        'od_surcharge',
        'od_discount_rate',
        'tp_basic',
        'tp_per_passenger',
        'tp_legal_driver',
        'tp_non_fare_passenger',
        'tp_bi_fuel_kit',
        'tp_pa_owner',
        'heads',
        'is_active',
        'wef_date',
        'expired_on',
    ];

    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'od_years' => 'integer',
            'tp_years' => 'integer',
            'wheels' => 'integer',
            'od_factor' => 'decimal:6',
            'od_surcharge' => 'decimal:6',
            'od_discount_rate' => 'decimal:6',
            'imt_23_rate' => 'decimal:6',
            'tp_basic' => 'decimal:2',
            'tp_per_passenger' => 'decimal:2',
            'tp_legal_driver' => 'decimal:2',
            'tp_non_fare_passenger' => 'decimal:2',
            'tp_bi_fuel_kit' => 'decimal:2',
            'tp_pa_owner' => 'decimal:2',
            'heads' => 'array',
            'is_active' => 'boolean',
            'wef_date' => 'date',
            'expired_on' => 'date',
        ]);
    }

    /** @return HasMany<InsIdvSlot, $this> */
    public function idvSlots(): HasMany
    {
        return $this->hasMany(InsIdvSlot::class, 'base_rule_id', 'id')->orderBy('year_no');
    }

    /** Active insurance base rules in effect today. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where(function ($q) {
                $q->whereNull('expired_on')
                    ->orWhere('expired_on', '>=', now()->toDateString());
            })
            ->where(function ($q) {
                $q->whereNull('wef_date')
                    ->orWhere('wef_date', '<=', now()->toDateString());
            });
    }

    /**
     * Most-specific match wins
     */
    public static function findBestMatch(array $criteria): ?self
    {
        $query = self::query()
            ->active()
            ->where('permit', $criteria['permit'] ?? null);

        foreach (['fuel_type', 'wheels', 'seating', 'cc_range', 'gvw_range', 'plan'] as $field) {
            if (! empty($criteria[$field])) {
                $query->where(function ($q) use ($field, $criteria) {
                    $q->where($field, $criteria[$field])->orWhereNull($field);
                });
            }
        }

        return $query->orderByRaw('
            (CASE WHEN fuel_type IS NOT NULL THEN 1 ELSE 0 END) +
            (CASE WHEN wheels IS NOT NULL THEN 1 ELSE 0 END) +
            (CASE WHEN seating IS NOT NULL THEN 1 ELSE 0 END) +
            (CASE WHEN cc_range IS NOT NULL THEN 1 ELSE 0 END) +
            (CASE WHEN gvw_range IS NOT NULL THEN 1 ELSE 0 END) +
            (CASE WHEN plan IS NOT NULL THEN 1 ELSE 0 END) DESC
        ')->first();
    }
}
