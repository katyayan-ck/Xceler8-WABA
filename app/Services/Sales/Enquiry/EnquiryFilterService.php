<?php

declare(strict_types=1);

namespace App\Services\Sales\Enquiry;

use App\Models\CRM\EnquiryFilter;
use App\Support\Entity\EntityService;
use App\Support\Entity\Field;

/**
 * Saved enquiry filter (DEC-123) — the only write path (DEC-050). The filter values are normalised by
 * EnquiryAudienceService::normalise() before they reach this service.
 *
 * @extends EntityService<EnquiryFilter>
 */
class EnquiryFilterService extends EntityService
{
    protected function model(): string
    {
        return EnquiryFilter::class;
    }

    /** Field definitions of a saved filter: a unique name, the filter values (JSON) and the active flag. */
    public function fields(): array
    {
        return [
            Field::text('name', 100)->label('Filter name')->required()->unique(),   // kept as typed: callers look it up by name
            Field::json('filters')->label('Filters')->required(),
            Field::flag('is_active')->label('Active'),
        ];
    }
}
