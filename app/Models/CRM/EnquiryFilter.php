<?php

namespace App\Models\CRM;

use App\Models\BaseModel;
use App\Models\User;
use App\Services\Sales\Enquiry\EnquiryFilterService;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A saved enquiry filter combination (DEC-123): a name and the filter values, shared with every enquiry viewer.
 * Written only through EnquiryFilterService; read by EnquiryAudienceService (the WhatsApp campaign module's audience).
 *
 * @property int $id
 * @property string $name
 * @property array<string, mixed> $filters
 * @property bool $is_active
 * @property int|null $created_by
 */
class EnquiryFilter extends BaseModel
{
    protected $table = 'xlr8_crm_enquiry_filters';

    protected string $entityService = EnquiryFilterService::class;

    protected $fillable = ['name', 'filters', 'is_active'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['filters' => 'array', 'is_active' => 'boolean'];
    }

    /**
     * The user who saved the filter.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
