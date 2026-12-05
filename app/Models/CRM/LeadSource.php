<?php

namespace App\Models\CRM;

use App\Models\BaseModel;
use App\Services\Sales\Lead\LeadSourceService;

/**
 * A lead source master (code, name, order, active flag).
 *
 * @property string|null $code
 * @property string|null $name
 * @property mixed $is_active
 */
class LeadSource extends BaseModel
{
    protected $table = 'xlr8_crm_lead_sources';

    protected $fillable = [
        'code', 'name', 'description', 'is_active', 'sort_order',
    ];

    protected $casts = [];

    /** Add the lead source's casts to the inherited ones. */
    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->casts = array_merge($this->casts, [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ]);
    }

    /** DEC-050 / DEC-177: the field rules and transforms live in the entity service (the only write path). */
    protected string $entityService = LeadSourceService::class;

    // ==================== RELATIONSHIPS ====================
    /** The leads from this source. */
    public function leads()
    {
        return $this->hasMany(Lead::class, 'source_code', 'code');
    }

    // Note: scopeActive() is already available from BaseModel
    // No need to redefine it here
}
