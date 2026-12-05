<?php

declare(strict_types=1);

namespace App\Services\Vehicle;

use App\Models\Vehicle\Color;
use App\Support\Entity\EntityService;
use App\Support\Entity\Field;

/**
 * Vehicle colours (`xlr8_vehicle_color`) — their only write path (DEC-050 / DEC-177, to-do 1.61). The fields are the
 * former `ColorRequest` rules and the model's column transforms, now in one place: segment / sub-segment / model /
 * variant references (live rows), a code unique across colours that never changes once saved (children reference it,
 * DEC-048), the name, the hex code (upper-case) and active. No screen writes here since the colour master screen was
 * retired (DEC-216, D-15); kept for the lead form's reference and the Track B migration.
 *
 *   app(ColorService::class)->create(['segment_code' => 'PV', 'sub_segment_code' => 'SUV', 'model_code' => 'THAR',
 *       'variant_code' => 'THAR-LX', 'code' => 'RED', 'name' => 'deep red', 'hex_code' => '#b00', 'is_active' => 1]);
 *
 * @extends EntityService<Color>
 */
final class ColorService extends EntityService
{
    protected function model(): string
    {
        return Color::class;
    }

    /** Field definitions of a colour (DEC-050). */
    public function fields(): array
    {
        return [
            Field::reference('segment_code', 'xlr8_vehicle_segment', 5)->synonyms('Segment')->label(__('vehicle.fields.segment_code'))->required(),
            Field::reference('sub_segment_code', 'xlr8_vehicle_subsegment', 20)->synonyms('SubSegment')->label(__('vehicle.fields.sub_segment_code'))->required(),
            Field::reference('model_code', 'xlr8_vehicle_model', 30)->synonyms('Model')->label(__('vehicle.fields.model'))->required(),
            Field::reference('variant_code', 'xlr8_vehicle_variant', 20)->label(__('vehicle.fields.variant'))->required(),
            Field::code('code', 5)->label(__('vehicle.fields.code'))->required()->unique()->immutable(),
            Field::name('name')->label(__('vehicle.fields.name'))->required(),
            Field::make('hex_code')->label(__('vehicle.fields.hex_code'))->format('Colour code, upper-case (#B00020)')
                ->transform('trim', 'uppercase')->rules('string', 'max:255'),
            Field::text('image')->label(__('vehicle.fields.image')),
            Field::flag('is_active')->label(__('vehicle.fields.is_active')),
        ];
    }
}
