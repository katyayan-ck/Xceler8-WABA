<?php

declare(strict_types=1);

namespace App\Models\Module\ServiceAddons;

use App\Models\BaseModel;
use App\Services\Sales\ServiceAddons\ShieldRsaPlanService;

/**
 * A Shield or RSA plan sold by the workshop (`xlr8_svc_shield_rsa`, DEC-295), pulled from the Shield / RSA Google sheet —
 * one row per product + plan registration number (Shield Reg Number / RSA Reg Number). Written only by
 * `ShieldRsaPlanService`. Not data-scoped yet (owner 17-11: no branch / location for now).
 *
 * @property int $id
 * @property string $product SHIELD | RSA
 * @property ?string $chassis_number
 * @property ?string $registration_number
 * @property ?int $odometer_reading
 * @property ?string $category
 * @property ?string $scheme
 * @property ?string $amount
 * @property ?string $receipt_number
 * @property ?string $receipt_date
 * @property ?string $sold_by_name
 * @property ?string $sold_by_designation
 * @property ?string $service_advisor
 * @property ?string $service_advisor_name
 * @property ?string $ser_adv_name
 * @property ?string $plan_number
 * @property ?string $plan_date
 * @property ?string $punched_by
 * @property ?int $import_log_id
 * @property ?int $source_row
 */
class ShieldRsaPlan extends BaseModel
{
    public const SHIELD = 'SHIELD';

    public const RSA = 'RSA';

    protected $table = 'xlr8_svc_shield_rsa';

    protected string $entityService = ShieldRsaPlanService::class;

    protected $fillable = [
        'product', 'chassis_number', 'registration_number', 'odometer_reading', 'category', 'scheme', 'amount',
        'receipt_number', 'receipt_date', 'sold_by_name', 'sold_by_designation', 'service_advisor', 'service_advisor_name',
        'ser_adv_name', 'plan_number', 'plan_date', 'punched_by', 'import_log_id', 'source_row',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return array_merge(parent::casts(), ['amount' => 'decimal:2', 'receipt_date' => 'date:Y-m-d', 'plan_date' => 'date:Y-m-d']);
    }
}
