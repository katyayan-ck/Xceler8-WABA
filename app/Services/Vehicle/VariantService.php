<?php

declare(strict_types=1);

namespace App\Services\Vehicle;

use App\Models\Vehicle\Variant;
use App\Models\Vehicle\VehicleModel;
use App\Services\Vehicle\Pricing\Prices\PriceGroups;
use App\Support\Entity\EntityService;
use App\Support\Entity\Field;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * Vehicle variant — the only write path (DEC-050). One row per colour: `code` is the full OEM
 * code, unique per `color_code`; segment / sub segment must agree with the variant's model.
 *
 * @extends EntityService<Variant>
 */
final class VariantService extends EntityService
{
    protected function model(): string
    {
        return Variant::class;
    }

    protected function naturalKey(): array
    {
        return ['code', 'color_code'];
    }

    /**
     * Field definitions of a variant (DEC-050): OEM code, model, names, colour, look-up ids (fuel, permit, body), specifications, prices.
     */
    public function fields(): array
    {
        $keyvalue = fn (string $name) => Field::integer($name, 1)
            ->label(__("vehicle.fields.{$name}"))
            ->rules(Rule::exists('xlr8_utils_keyvalue', 'id')->whereNull('deleted_at'));

        return [
            Field::reference('segment_code', 'xlr8_vehicle_segment', 5)->synonyms('Segment')->label(__('vehicle.fields.segment_code'))->required(),
            Field::reference('sub_segment_code', 'xlr8_vehicle_subsegment', 20)->synonyms('SubSegment')->label(__('vehicle.fields.sub_segment_code')),
            Field::reference('model_code', 'xlr8_vehicle_model', 30)->synonyms('Model')->label(__('vehicle.fields.model_code'))->required(),
            Field::code('code', 40)->family('variant')->label(__('vehicle.fields.code'))->format('Full OEM code (A-Z 0-9), max 40')
                ->required()->unique(['color_code'])->immutable(),
            Field::text('color')->label('Colour')->transform('strip_tags', 'trim_spaces', 'uppercase'),
            Field::code('color_code', 10)->label('Colour Code'),
            // DEC-236: a variant is one price point — its OEM code without the colour, its colours, and (on a merged colour row) the variant it joined
            Field::code('stem_code', 40)->label(__('vehicle.fields.stem_code')),
            Field::text('colours', 2000)->label(__('vehicle.fields.colours'))->format('CODE:Name,CODE:Name (e.g. GR:GREEN,BL:BLUE)')
                ->transform(fn (string $v) => PriceGroups::format(PriceGroups::parse($v)))->rules('regex:/^[A-Z0-9]{1,4}:[^,:]+(,[A-Z0-9]{1,4}:[^,:]+)*$/'),
            Field::code('merged_into', 40)->label(__('vehicle.fields.merged_into')),
            // DEC-205: the colour's RGB hex (#RRGGBB); "abc", "#aabbcc" and "AABBCC" are accepted and stored as "#AABBCC"
            Field::text('color_hex', 7)->label(__('vehicle.fields.color_hex'))->format('#RRGGBB (e.g. #1F3A93)')
                ->transform('trim', fn (string $v) => ColourHexService::normalise($v) ?? $v)->rules('regex:/^#[0-9A-F]{6}$/'),
            Field::nameAsTyped('oem_name')->label(__('vehicle.fields.oem_name'))->required(),   // DEC-252: names keep their case
            Field::nameAsTyped('custom_name')->label(__('vehicle.fields.custom_name')),
            Field::nameAsTyped('display_name')->label(__('vehicle.fields.display_name')),
            // not required on create: a price-list stub has no taxi flag yet — completeness asks for it (DEC-073)
            Field::make('taxi_price')->label(__('vehicle.fields.taxi_price'))->format('YES / NO (Y / N accepted)')
                ->transform('trim', 'uppercase', fn (string $v) => ['Y' => 'YES', 'N' => 'NO'][$v] ?? $v)->rules('in:YES,NO'),
            $keyvalue('permit_id'),
            $keyvalue('fuel_type_id'),
            $keyvalue('body_type_id'),
            $keyvalue('body_make_id'),
            $keyvalue('status_id'),
            Field::integer('seating_capacity', 1)->label(__('vehicle.fields.seating_capacity')),
            Field::integer('wheels', 1)->label(__('vehicle.fields.wheels')),
            Field::integer('gvw', 0)->label(__('vehicle.fields.gvw')),
            Field::text('cc_capacity')->label(__('vehicle.fields.cc_capacity')),
            // one spelling per value: "At" / "AT" → Automatic, "Mt" / "MT" → Manual (the OEM sheets mix both, DEC-073)
            Field::name('transmission')->label(__('vehicle.fields.transmission'))
                ->transform(fn (string $v) => match (strtoupper(trim($v))) {
                    'AT' => 'Automatic', 'MT' => 'Manual', default => $v
                }),
            Field::text('drivetrain')->label(__('vehicle.fields.drivetrain'))->transform('uppercase'),
            Field::text('motor', 50)->label('Motor'),
            // stored as a percent (40); the OEM Vehicle Info sheets give a fraction (0.4) — DEC-073
            Field::percent('gst_percent')->label('GST %')->rules('max:100')
                ->transform(fn (string $v) => is_numeric($v) && (float) $v > 0 && (float) $v < 1 ? (string) round((float) $v * 100, 2) : $v),
            Field::text('shield_pack', 25)->label('Shield Pack')->transform('uppercase'),
            // DEC-277: the accessories pack value (₹); blank = no rule — the accessories discount then needs pack × Acc Dsc Elg chosen
            Field::number('accessories_pack')->label(__('vehicle.fields.accessories_pack'))->format('Amount in ₹ (e.g. 25000); blank = no pack rule'),
            Field::flag('is_csd', false)->label(__('vehicle.fields.is_csd')),
            Field::text('csd_index')->label(__('vehicle.fields.csd_index')),
            // DEC-278: no is_active — `status_id` (above) is the only on-sale flag; a new vehicle starts FRESH
        ];
    }

    protected function beforeCreate(array &$data): void
    {
        // DEC-236: the stem defaults to the code without its 2-character colour (an LMM TZU stub passes its full code)
        if (blank($data['stem_code'] ?? null) && filled($data['code'] ?? null)) {
            $data['stem_code'] = PriceGroups::stem((string) $data['code']);
        }
        $this->assertHierarchy($data);
        // DEC-278: a vehicle created without a status is FRESH (never completed, not on sale)
        $data['status_id'] ??= Variant::statusId(VehicleService::STATUS_FRESH) ?? Variant::statusId(VehicleService::STATUS_INCOMPLETE);
        $this->assertActivatable(new Variant, $data);
        $data['full_codes'] = self::fullCodes($data['code'] ?? null, $data['stem_code'] ?? null, $data['colours'] ?? null);
    }

    protected function beforeUpdate(Model $model, array &$data): void
    {
        $this->assertHierarchy(array_merge($model->only(['segment_code', 'sub_segment_code', 'model_code']), $data));
        /** @var Variant $model */
        $this->assertActivatable($model, $data);
        $merged = array_merge($model->only(['code', 'stem_code', 'colours']), array_intersect_key($data, array_flip(['code', 'stem_code', 'colours'])));
        $data['full_codes'] = self::fullCodes($merged['code'] ?? null, $merged['stem_code'] ?? null, $merged['colours'] ?? null);
    }

    /**
     * DEC-276 (owner 19-11): every full OEM code (with colour) of a vehicle, space-separated, upper case — its own code
     * and the code without colour joined to each colour of `colours` (DEC-236). Hidden: never shown or exported, only
     * searched (the variant list's Smart Search). Never typed: set on every write from code / stem / colours.
     *
     *   VariantService::fullCodes('1AM2NW1T9MBB1BL', '1AM2NW1T9MBB1', 'BL:BLACK,WS:WHITE');   // "1AM2NW1T9MBB1BL 1AM2NW1T9MBB1WS"
     */
    public static function fullCodes(?string $code, ?string $stem, ?string $colours): ?string
    {
        $code = strtoupper(trim((string) $code));
        $stem = strtoupper(trim((string) $stem)) ?: ($code !== '' ? PriceGroups::stem($code) : '');
        $out = $code !== '' ? [$code => true] : [];
        if ($stem !== '' && $stem !== $code) {
            foreach (array_keys(PriceGroups::parse($colours)) as $colour) {
                $out[$stem.strtoupper((string) $colour)] = true;
            }
        }

        return $out === [] ? null : implode(' ', array_keys($out));
    }

    /**
     * Only a complete vehicle may be Active (DEC-073; DEC-278: Active is the status) — from any screen, import or service.
     *
     * @param  array<string, mixed>  $data
     */
    private function assertActivatable(Variant $model, array $data): void
    {
        $status = array_key_exists('status_id', $data) ? $data['status_id'] : $model->status_id;
        $activeId = Variant::statusId(VehicleService::STATUS_ACTIVE);
        if ($activeId === null || $status === null || (int) $status !== $activeId) {
            return;
        }
        $probe = (clone $model)->forceFill($data);
        $missing = app(VehicleCompleteness::class)->missingLabels($probe);
        if ($missing !== []) {
            $this->fail('status_id', 'Only a complete vehicle can be Active. Missing: '.implode(', ', $missing).'.');
        }
    }

    /**
     * The variant's segment / sub segment must be its model's.
     *
     * @param  array<string, mixed>  $data
     */
    private function assertHierarchy(array $data): void
    {
        $model = VehicleModel::where('code', $data['model_code'] ?? null)->first(['segment_code', 'sub_segment_code']);
        if (! $model) {
            return; // model_code existence is a field rule
        }
        if (($data['segment_code'] ?? null) !== $model->segment_code) {
            $this->fail('segment_code', "Model {$data['model_code']} belongs to segment {$model->segment_code}.");
        }
        if ($model->sub_segment_code && ($data['sub_segment_code'] ?? null) !== $model->sub_segment_code) {
            $this->fail('sub_segment_code', "Model {$data['model_code']} belongs to sub segment {$model->sub_segment_code}.");
        }
    }
}
