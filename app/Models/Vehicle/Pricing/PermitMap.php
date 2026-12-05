<?php

namespace App\Models\Vehicle\Pricing;

use App\Models\BaseModel;
use App\Services\Vehicle\Pricing\Rules\PermitMapService;
use Illuminate\Database\Eloquent\Builder;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Vehicle permit (+ wheels) → the RTO rule permit and the insurance permit a snapshot uses (DEC-073 / DEC-078):
 * e.g. a Private vehicle with Taxi Price = Yes also gets a Passenger snapshot → RTO "Passenger", insurance "Passenger"
 * (DEC-204: the RTO sheet's "Taxi" 4-wheel row is stored as Passenger through the synonym TAXI → Passenger); MISC →
 * "Ambulance" / "Misc".
 *
 * @property int $id
 * @property string $vehicle_permit
 * @property int|null $wheels
 * @property string $rto_permit
 * @property string $insu_permit
 * @property string|null $label
 * @property bool $is_active
 */
class PermitMap extends BaseModel implements Auditable
{
    use AuditableTrait;   // DEC-108: changes show in System → Audit log

    protected $table = 'xlr8_vehicle_pricing_permit_map';

    protected string $entityService = PermitMapService::class;

    protected $fillable = ['vehicle_permit', 'wheels', 'rto_permit', 'insu_permit', 'label', 'is_active'];

    protected function casts(): array
    {
        return array_merge(parent::casts(), ['wheels' => 'integer', 'is_active' => 'boolean']);
    }

    /** Only active permit mappings. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
