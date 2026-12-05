<?php

namespace Tests\Feature\Vehicle;

use App\Models\CRM\Lead;
use App\Models\User;
use App\Models\Vehicle\Pricing\Pricing;
use App\Models\Vehicle\Variant;
use App\Rules\VehicleVariant;
use App\Services\OrgService;
use App\Services\Vehicle\VehicleService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Validator;
use Tests\Concerns\MakesSalesRecords;
use Tests\TestCase;

/**
 * DEC-165 (owner 15-10): a vehicle row's code is the variant's OEM code + the 2-character colour, so every vehicle
 * dropdown lists a variant once and then all its colours; a record stores the full code of the chosen colour, and the
 * saved values reload into the dropdowns. DEC-166: the Sales Consultant dropdowns list the consultant designations.
 */
class VariantColourOptionsTest extends TestCase
{
    use DatabaseTransactions, MakesSalesRecords;

    private string $key;

    private string $modelCode;

    protected function setUp(): void
    {
        parent::setUp();
        $this->key = 'ZQV'.strtoupper(substr(uniqid(), -6)).'X1';
        $vehicles = app(VehicleService::class);
        foreach (['WH' => 'WHITE', 'RD' => 'RED', 'BK' => 'BLACK'] as $colour => $name) {
            $code = $this->key.$colour;
            $vehicles->createStubFromPriceList($code, 'ZETA VAR', 'Z8', 'Price List PV');
            $vehicles->applyVehicleInfo($vehicles->findByOemCode($code), ['segment' => 'PV', 'sub_segment' => 'PV', 'fuel' => 'DIESEL', 'seating' => '7',
                'wheels' => '4', 'transmission' => 'Manual', 'drivetrain' => 'RWD', 'body_make' => 'SUV', 'body_type' => 'COMPLETE', 'cc' => '2184',
                'gst_percent' => '40', 'permit' => 'PRIVATE', 'taxi_price' => 'N', 'custom_model' => 'Zeta', 'custom_variant' => 'Z8',
                'display_name' => 'Zeta Z8 Var', 'colour_name' => $name, 'status' => 'ACTIVE']);
        }
        $this->modelCode = (string) Variant::query()->where('code', $this->key.'WH')->value('model_code');
    }

    public function test_a_variant_is_listed_once_with_all_its_colours(): void
    {
        $vehicles = app(VehicleService::class);

        $mine = $vehicles->variantOptions($this->modelCode)->where('code', $this->key);
        $this->assertCount(1, $mine, 'one entry for the three colour rows');
        $this->assertSame(3, $mine->first()->colours);
        $this->assertSame(['BK', 'RD', 'WH'], $vehicles->colorOptions($this->key)->pluck('code')->sort()->values()->all(), 'by variant code');
        $this->assertCount(3, $vehicles->colorOptions($this->key.'RD'), 'by any colour\'s full code');
        $this->assertSame($this->key.'RD', $vehicles->colorOptions($this->key)->firstWhere('code', 'RD')->variant_code);

        $this->assertArrayHasKey($this->key, OrgService::variants($this->modelCode), 'the enquiry / lead list too');
        $this->assertArrayNotHasKey($this->key.'WH', OrgService::variants($this->modelCode));
        $this->assertCount(3, OrgService::colors($this->key.'WH'));
        $this->assertCount(1, $vehicles->variantGroupOptions($this->modelCode)->filter(fn ($v) => str_starts_with($v['code'], $this->key)), 'the quotation list');
    }

    /** Owner 15-10 (Scorpio-N): one variant name over several OEM code series is one entry with all their colours. */
    public function test_code_series_of_the_same_variant_name_are_one_entry(): void
    {
        $vehicles = app(VehicleService::class);
        $older = 'ZQA'.substr($this->key, 3);   // an older code series ('ZQA…' sorts before 'ZQV…') of the same variant
        foreach (['WH' => 'WHITE', 'GN' => 'GREEN'] as $colour => $name) {
            $code = $older.$colour;
            $vehicles->createStubFromPriceList($code, 'ZETA VAR', 'Z8', 'Price List PV');
            $vehicles->applyVehicleInfo($vehicles->findByOemCode($code), ['segment' => 'PV', 'sub_segment' => 'PV', 'fuel' => 'DIESEL', 'seating' => '7',
                'wheels' => '4', 'transmission' => 'Manual', 'drivetrain' => 'RWD', 'body_make' => 'SUV', 'body_type' => 'COMPLETE', 'cc' => '2184',
                'gst_percent' => '40', 'permit' => 'PRIVATE', 'taxi_price' => 'N', 'custom_model' => 'Zeta', 'custom_variant' => 'Z8',
                'display_name' => 'Zeta Z8 Var', 'colour_name' => $name, 'status' => 'ACTIVE']);
        }

        $mine = $vehicles->variantOptions($this->modelCode)->where('name', 'Z8');   // DEC-242: the entry is named by the shared Custom Variant
        $this->assertCount(1, $mine, 'two code series, one variant');
        $this->assertSame($this->key, $mine->first()->code, 'keyed by the newest series');
        $colours = $vehicles->colorOptions($older.'WH')->pluck('variant_code', 'code');
        $this->assertSame(['BK', 'GN', 'RD', 'WH'], $colours->keys()->sort()->values()->all(), 'colours of both series');
        $this->assertSame($this->key.'WH', $colours['WH'], 'a colour both series have → the newest series');
        $this->assertSame($older.'GN', $colours['GN'], 'a colour only the older series has → that series');
        $this->assertSame($this->key, variant_key($older.'GN'), 'a record saved on the older series reloads into the same entry');
    }

    /** Owner rule 15-10: special colours priced differently must carry a different variant name — the check flags them. */
    public function test_one_name_with_different_oem_prices_is_flagged(): void
    {
        $vehicles = app(VehicleService::class);
        $mine = fn () => collect($vehicles->namePriceConflicts())->firstWhere('model', $this->modelCode);
        $price = fn (string $code, int $amount) => (new Pricing)->forceFill(['model_code' => $code, 'channel' => 'normal', 'price_list' => 'PV',
            'wef_date' => '2026-10-01', 'is_active' => true, 'ex_showroom_price' => $amount])->saveQuietly();

        $price($this->key.'WH', 1000000);
        $price($this->key.'RD', 1000000);
        $this->assertNull($mine(), 'same price, same name — fine');

        $price($this->key.'BK', 1050000);   // a "Black Edition" left under the same name
        $conflict = $mine();
        $this->assertNotNull($conflict);
        $this->assertSame(['1000000.00', '1050000.00'], collect($conflict['prices'])->sort()->values()->all());
    }

    public function test_a_record_stores_the_full_code_of_the_chosen_colour(): void
    {
        $vehicles = app(VehicleService::class);
        $this->assertSame($this->key.'BK', $vehicles->colourVariantCode($this->key, 'BK'));
        $this->assertSame($this->key.'RD', $vehicles->colourVariantCode($this->key.'WH', 'rd'), 'another colour of the same variant');
        $this->assertStringStartsWith($this->key, (string) $vehicles->colourVariantCode($this->key, null), 'no colour: a row of the variant');
        $this->assertSame('UNKNOWN-CODE', $vehicles->colourVariantCode('UNKNOWN-CODE', 'WH'));
        $this->assertSame($this->key, variant_key($this->key.'WH'), 'what the forms compare saved values with');

        $enquiry = $this->anEnquiry();
        $enquiry->forceFill(['model_code' => $this->modelCode, 'variant_code' => $this->key, 'color_code' => 'RD'])->save();
        $this->assertSame($this->key.'RD', $enquiry->fresh()->variant_code);

        $lead = Lead::withoutDataScope()->first() ?? $this->markTestSkipped('No lead in the test copy (a new lead needs a colour-master row; that master is empty — D-15 / D-18).');
        $lead->forceFill(['model_code' => $this->modelCode, 'variant_code' => $this->key, 'color_code' => 'BK'])->save();
        $this->assertSame($this->key.'BK', $lead->fresh()->variant_code);

        $this->assertTrue(Validator::make(['v' => $this->key], ['v' => [new VehicleVariant]])->passes(), 'the dropdown value validates');
        $this->assertFalse(Validator::make(['v' => 'NOPE'], ['v' => [new VehicleVariant]])->passes());
    }

    public function test_the_enquiry_variant_and_colour_lookups_return_the_grouped_lists(): void
    {
        $this->actingAs(User::role('superadmin')->firstOrFail(), 'backpack');

        $this->getJson(route('sales.enquiry.get-variants', $this->modelCode))->assertOk()->assertJsonPath($this->key.'.name', 'Z8');
        $colours = $this->getJson(route('sales.enquiry.get-colors', $this->key))->assertOk()->json();
        $this->assertSame(['BK', 'RD', 'WH'], collect(array_keys($colours))->sort()->values()->all());
    }

    /** DEC-166: the consultant dropdowns list the users of the consultant designations (they were empty: "CNS"). */
    public function test_the_sales_consultant_lists_are_not_empty(): void
    {
        $codes = OrgService::salesConsultantDesignations();
        $this->assertNotSame('', $codes);
        $users = OrgService::getUsers(desigCode: $codes);
        if ($users === []) {
            $this->markTestSkipped('No employee holds a consultant designation in the test copy.');
        }
        $this->assertNotEmpty(OrgService::usersByDesignation($codes));
        $this->assertNotEmpty(OrgService::salesConsultants());

        $this->actingAs(User::role('superadmin')->firstOrFail(), 'backpack');
        $first = collect($users)->first();
        $this->get(route('sales.enquiry.create'))->assertOk()->assertSee((string) $first['emp_code']);
    }
}
