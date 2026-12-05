<?php

declare(strict_types=1);

namespace App\Services\Sales\Lead;

use App\Models\CRM\LeadSource;
use App\Support\Entity\EntityService;
use App\Support\Entity\Field;

/**
 * Lead sources (`xlr8_crm_lead_sources`) — their only write path (DEC-050 / DEC-177, to-do 1.61). The fields are the
 * former `LeadSourceRequest` rules and the model's transforms: a unique upper-case code of 3–10 characters, the name, a
 * description, active.
 * Open (owner): the code can still be changed on edit, as before, although leads reference it by code.
 *
 * @extends EntityService<LeadSource>
 */
final class LeadSourceService extends EntityService
{
    protected function model(): string
    {
        return LeadSource::class;
    }

    /** Field definitions of a lead source (DEC-050). */
    public function fields(): array
    {
        return [
            Field::make('code')->label(__('sales.fields.code'))->format('Code, upper-case, 3–10 characters')
                ->transform('trim', 'uppercase')->rules('string', 'min:3', 'max:10')->required()->unique(),
            Field::text('name', 100)->label(__('sales.fields.name'))->required(),
            Field::make('description')->label(__('sales.fields.description'))->transform('trim')->rules('string'),
            Field::flag('is_active')->label(__('sales.fields.is_active')),
            Field::integer('sort_order')->label(__('sales.fields.sort_order')),
        ];
    }
}
