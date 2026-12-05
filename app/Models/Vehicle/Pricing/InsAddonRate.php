<?php

namespace App\Models\Vehicle\Pricing;

use App\Models\BaseModel;
use App\Services\Vehicle\Pricing\Rules\InsAddonRateService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property int $id
 * @property int|null $import_session_id
 * @property int|null $base_rule_id
 * @property string $insurance_company
 * @property string|null $permit
 * @property string $addon_slug
 * @property string|null $addon_name
 * @property string $rate_type
 * @property string $rate_value
 * @property string|null $rate_text
 * @property string $applies_on
 * @property Carbon|null $wef_date
 * @property Carbon|null $expired_on
 * @property bool $is_active
 */
class InsAddonRate extends BaseModel implements Auditable
{
    use AuditableTrait;   // DEC-108: changes show in System → Audit log

    protected $table = 'xlr8_vehicle_pricing_ins_addon_rates';

    /** Columns = the entity service's fields (DEC-050/056); the service owns their rules. */
    protected string $entityService = InsAddonRateService::class;

    protected $fillable = [
        'import_session_id',
        'base_rule_id',
        'insurance_company',
        'permit',
        'addon_slug',
        'addon_name',
        'rate_type',
        'rate_value',
        'rate_text',
        'applies_on',
        'is_active',
        'wef_date',
        'expired_on',
    ];

    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'rate_value' => 'decimal:4',
            'conditions' => 'array',
            'is_active' => 'boolean',
            'wef_date' => 'date',
            'expired_on' => 'date',
        ]);
    }

    /** Active add-on rates in effect today. */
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

    /** Rates of one insurance company and permit. */
    public function scopeForCompanyPermit(Builder $query, string $company, string $permit): Builder
    {
        return $query->where('insurance_company', $company)
            ->where('permit', $permit);
    }
}
