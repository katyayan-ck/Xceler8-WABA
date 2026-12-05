<?php

namespace App\Models\Vehicle\Pricing;

use App\Models\BaseModel;
use App\Models\Vehicle\Accessory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One row per accessory the import adds or re-prices (DEC-217, BUG-301): the values before and after (`payload`), the
 * WEF from which the new price applies and what the import did (`insert` / `update`). Written only by
 * `PricingHistoryService::accessory()`.
 *
 * @property int $id
 * @property int|null $accessory_id
 * @property string $part_no
 * @property Carbon|null $wef_date
 * @property string $action
 * @property array<string, mixed>|null $payload
 */
class AccessoryHistory extends BaseModel
{
    protected $table = 'xlr8_vehicle_pricing_accessory_history';

    protected $fillable = ['accessory_id', 'part_no', 'wef_date', 'action', 'payload'];

    protected function casts(): array
    {
        return array_merge(parent::casts(), ['payload' => 'array', 'wef_date' => 'date']);
    }

    /** @return BelongsTo<Accessory, $this> */
    public function accessory(): BelongsTo
    {
        return $this->belongsTo(Accessory::class, 'accessory_id');
    }
}
