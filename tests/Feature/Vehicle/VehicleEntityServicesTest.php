<?php

namespace Tests\Feature\Vehicle;

use App\Models\Vehicle\Segment;
use App\Models\Vehicle\SubSegment;
use App\Models\Vehicle\Variant;
use App\Models\Vehicle\VehicleModel;
use App\Services\Vehicle\SegmentService;
use App\Services\Vehicle\VariantService;
use App\Services\Vehicle\VehicleModelService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * DEC-050: one field-rule set per entity, enforced by its service for every entry point
 * (the CRUD controllers and the vehicle import call exactly these methods).
 */
class VehicleEntityServicesTest extends TestCase
{
    use DatabaseTransactions;

    private function aSubSegment(): object
    {
        return SubSegment::query()->toBase()->where('is_active', 1)->first(['code', 'segment_code']);
    }

    public function test_codes_are_normalised_the_same_way_for_every_caller(): void
    {
        $sub = $this->aSubSegment();

        $model = app(VehicleModelService::class)->create([
            'segment_code' => strtolower($sub->segment_code),
            'sub_segment_code' => ' '.strtolower($sub->code).' ',
            'code' => '  zeta roxx + ',
            'name' => 'zeta roxx',
            'is_active' => 'Yes',
        ]);

        $this->assertSame('ZETA-ROXX-PLUS', $model->code);
        $this->assertSame('zeta roxx', $model->name);   // DEC-252: names keep the case they were typed in
        $this->assertSame($sub->code, $model->sub_segment_code);
        $this->assertTrue((bool) $model->is_active);
    }

    public function test_invalid_input_is_rejected_with_field_errors(): void
    {
        try {
            app(VehicleModelService::class)->create(['segment_code' => 'NOPE', 'code' => '', 'name' => '']);
            $this->fail('Expected a ValidationException');
        } catch (ValidationException $e) {
            $this->assertEqualsCanonicalizing(['segment_code', 'code', 'name'], array_keys($e->errors()));
        }
    }

    public function test_code_is_immutable_and_absent_fields_keep_their_value(): void
    {
        $sub = $this->aSubSegment();
        $service = app(VehicleModelService::class);
        $model = $service->create(['segment_code' => $sub->segment_code, 'sub_segment_code' => $sub->code, 'code' => 'ZT-IMM', 'name' => 'Zeta Imm']);

        $service->update($model, ['code' => 'ZT-CHANGED', 'name' => 'Zeta Renamed']);

        $this->assertDatabaseHas('xlr8_vehicle_model', ['id' => $model->id, 'code' => 'ZT-IMM', 'name' => 'Zeta Renamed', 'segment_code' => $sub->segment_code]);
    }

    public function test_business_rules_run_for_every_caller(): void
    {
        $sub = $this->aSubSegment();
        $other = Segment::query()->toBase()->where('code', '!=', $sub->segment_code)->value('code');
        $models = app(VehicleModelService::class);

        $this->expectException(ValidationException::class);
        $models->create(['segment_code' => $other, 'sub_segment_code' => $sub->code, 'code' => 'ZT-MISMATCH', 'name' => 'Mismatch']);
    }

    public function test_variant_upsert_is_keyed_on_code_and_colour(): void
    {
        $sub = $this->aSubSegment();
        app(VehicleModelService::class)->create(['segment_code' => $sub->segment_code, 'sub_segment_code' => $sub->code, 'code' => 'ZT-UPS', 'name' => 'Zeta Ups']);
        $variants = app(VariantService::class);
        $row = ['segment_code' => $sub->segment_code, 'sub_segment_code' => $sub->code, 'model_code' => 'ZT-UPS', 'code' => '1ZT2UPS0000WR', 'oem_name' => 'ZETA UPS', 'taxi_price' => 'no'];

        $variants->upsert($row + ['color' => 'warm red', 'color_code' => 'wr']);
        $variants->upsert($row + ['color' => 'white', 'color_code' => 'ws']);
        $variants->upsert($row + ['color' => 'warm red metallic', 'color_code' => 'WR']);

        $this->assertSame(2, Variant::query()->where('code', '1ZT2UPS0000WR')->count());
        $this->assertDatabaseHas('xlr8_vehicle_variant', ['code' => '1ZT2UPS0000WR', 'color_code' => 'WR', 'color' => 'WARM RED METALLIC', 'taxi_price' => 'NO']);
    }

    public function test_taxi_price_accepts_only_yes_or_no(): void
    {
        $sub = $this->aSubSegment();
        $model = VehicleModel::where('segment_code', $sub->segment_code)->where('sub_segment_code', $sub->code)->value('code')
            ?? app(VehicleModelService::class)->create(['segment_code' => $sub->segment_code, 'sub_segment_code' => $sub->code, 'code' => 'ZTTAXIM', 'name' => 'Zeta Taxi'])->code;

        $this->expectException(ValidationException::class);
        app(VariantService::class)->create(['segment_code' => $sub->segment_code, 'sub_segment_code' => $sub->code, 'model_code' => $model, 'code' => '1ZTTAXI', 'oem_name' => 'X', 'taxi_price' => 'maybe']);
    }

    public function test_the_model_backstop_uses_the_service_definition(): void
    {
        $this->assertSame(app(SegmentService::class)->transformations()['code'], ['trim', 'uppercase_alphanumeric_dash_underscore']);

        $model = new VehicleModel(['code' => 'thar roxx', 'name' => 'thar roxx', 'segment_code' => 'pv']);
        $model->applyColumnTransformations();
        $this->assertSame('THAR-ROXX', $model->code);
    }

    /** DEC-154: moving a model to another sub-segment carries its variants (they must match their model). */
    public function test_a_model_moved_to_another_sub_segment_carries_its_variants(): void
    {
        $subs = SubSegment::query()->where('is_active', true)->get(['code', 'segment_code'])->groupBy('segment_code')->first(fn ($g) => $g->count() >= 2);
        if (! $subs) {
            $this->markTestSkipped('No segment with two sub-segments on the test copy.');
        }
        [$from, $to] = [$subs[0], $subs[1]];
        $models = app(VehicleModelService::class);
        $model = $models->create(['segment_code' => $from->segment_code, 'sub_segment_code' => $from->code, 'code' => 'ZT-MOVE', 'name' => 'Zeta Move']);
        $variant = app(VariantService::class)->create(['segment_code' => $from->segment_code, 'sub_segment_code' => $from->code, 'model_code' => 'ZT-MOVE', 'code' => '1ZTMOVEWH', 'oem_name' => 'Zeta Move AX']);

        $models->update($model, ['sub_segment_code' => $to->code]);

        $this->assertSame($to->code, $variant->fresh()->sub_segment_code);
        app(VariantService::class)->update($variant->fresh(), ['oem_name' => 'Zeta Move AX2']);   // still editable
        $this->assertSame('ZETA MOVE AX2', strtoupper((string) $variant->fresh()->oem_name));
    }
}
