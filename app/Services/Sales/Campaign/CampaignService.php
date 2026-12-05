<?php

declare(strict_types=1);

namespace App\Services\Sales\Campaign;

use App\Models\CRM\Campaign;
use App\Support\Entity\EntityService;
use App\Support\Entity\Field;

/**
 * Sales campaigns (`xlr8_crm_campaigns`) — their only write path (DEC-177, to-do 1.61). The fields are the former
 * `CampaignRequest` rules (every field required; the codes are not checked against the masters, as before) and the
 * model's column transforms: the name in Title Case, the codes upper-case; `forever` (no end) defaults to no.
 *
 *   app(CampaignService::class)->create(['name' => 'diwali mela', 'segment_code' => 'pv', 'model_code' => 'THAR',
 *       'activity_code' => 'MELA', 'start_date' => '2026-10-20', 'end_date' => '2026-10-25', 'branch_code' => 'BKN',
 *       'location_code' => 'BKN01']);
 *
 * @extends EntityService<Campaign>
 */
final class CampaignService extends EntityService
{
    protected function model(): string
    {
        return Campaign::class;
    }

    protected function naturalKey(): array
    {
        return ['id'];
    }

    /** Field definitions of a campaign (DEC-050). */
    public function fields(): array
    {
        $code = fn (string $name) => Field::text($name, 25)->transform('trim', 'uppercase')->label(__("sales.fields.{$name}"))->required();

        return [
            Field::name('name', 110)->label(__('sales.fields.name'))->required(),
            $code('segment_code'),
            $code('model_code'),
            $code('activity_code'),
            Field::date('start_date')->label(__('sales.fields.start_date'))->required(),
            Field::date('end_date')->label(__('sales.fields.end_date'))->required(),
            Field::flag('forever', false)->label('Forever'),
            $code('branch_code'),
            $code('location_code'),
        ];
    }
}
