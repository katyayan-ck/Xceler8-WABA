<?php

declare(strict_types=1);

namespace App\Models\Module\ServiceAddons;

use App\Models\BaseModel;
use App\Services\Sales\ServiceAddons\MaxicareTreatmentService;

/**
 * A Maxicare treatment done in the workshop (`xlr8_svc_maxicare_treatments`, DEC-295), pulled from the Maxicare Service
 * Google sheet — one row per Treatment Service + Chassis No. + Service RO Number. Written only by
 * `MaxicareTreatmentService`. Not data-scoped yet (owner 17-11: no branch / location for now).
 *
 * @property int $id
 * @property ?string $mobile
 * @property ?string $full_name
 * @property ?string $role
 * @property ?string $vertical
 * @property ?string $segment
 * @property ?string $working_location
 * @property ?string $treatment_location
 * @property ?string $cxm_name
 * @property ?string $service_manager_name
 * @property ?string $vehicle_model
 * @property ?string $treatment_service
 * @property ?string $chassis_number
 * @property ?string $ro_number
 * @property ?string $remarks
 * @property ?int $import_log_id
 * @property ?int $source_row
 */
class MaxicareTreatment extends BaseModel
{
    protected $table = 'xlr8_svc_maxicare_treatments';

    protected string $entityService = MaxicareTreatmentService::class;

    protected $fillable = [
        'mobile', 'full_name', 'role', 'vertical', 'segment', 'working_location', 'treatment_location', 'cxm_name',
        'service_manager_name', 'vehicle_model', 'treatment_service', 'chassis_number', 'ro_number', 'remarks',
        'import_log_id', 'source_row',
    ];
}
