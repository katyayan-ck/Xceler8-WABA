<?php

namespace Tests\Feature\Vehicle;

use App\Models\Vehicle\Accessory;
use App\Services\Vehicle\Accessories\AccessoryItemService;
use App\Services\Vehicle\AccessoryService;
use App\Services\Vehicle\VehicleService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * DEC-161: colour and booking-accessory names used to be read from two empty legacy tables (`xlr8_vehicle_color`,
 * `xlr8_booking_accessories`), so bookings, quotations and the OTF form showed codes, "N/A" or nothing. Colour names now
 * come from the vehicle rows (one row per colour) and accessory names from the accessory master by part number.
 */
class LegacyLookupsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_a_colour_code_is_named_from_the_vehicle_rows_preferring_the_vehicles_model(): void
    {
        $code = 'ZQC'.strtoupper(substr(uniqid(), -5)).'QZ';
        $vehicles = app(VehicleService::class);
        $vehicles->createStubFromPriceList($code, 'ZETA COLOUR', 'Z8', 'Price List PV');
        $vehicles->applyVehicleInfo($vehicles->findByOemCode($code), ['segment' => 'PV', 'sub_segment' => 'PV', 'fuel' => 'DIESEL',
            'seating' => '7', 'wheels' => '4', 'transmission' => 'Manual', 'drivetrain' => 'RWD', 'body_make' => 'SUV', 'body_type' => 'COMPLETE',
            'cc' => '2184', 'gst_percent' => '40', 'permit' => 'PRIVATE', 'taxi_price' => 'N', 'custom_model' => 'Zeta', 'custom_variant' => 'Z8',
            'display_name' => 'Zeta Z8 Colour', 'colour_name' => 'QUARTZ GREY', 'status' => 'ACTIVE']);
        $variant = $vehicles->findByOemCode($code);

        $this->assertSame($variant->color, $vehicles->colorName('qz', $code));
        $this->assertSame([$variant->color_code => $variant->color], array_intersect_key($vehicles->colorNames(['QZ', '', null], $code), ['QZ' => 1]));
        $this->assertNull($vehicles->colorName('Z9NOSUCH'));
        $this->assertNull($vehicles->colorName(null));
    }

    public function test_booking_accessory_part_numbers_are_named_in_order_and_unknown_ones_skipped(): void
    {
        $first = 'ZQP'.strtoupper(substr(uniqid(), -6));
        $second = 'ZQR'.strtoupper(substr(uniqid(), -6));
        $items = app(AccessoryItemService::class);
        $items->create(['part_no' => $first, 'type' => Accessory::ALL_TYPES[0], 'item' => 'Zeta mud flaps', 'ndp' => 800, 'mrp' => 1000]);
        $items->create(['part_no' => $second, 'type' => Accessory::ALL_TYPES[0], 'item' => 'Zeta seat covers', 'ndp' => 900, 'mrp' => 1200]);

        $names = app(AccessoryService::class)->itemNames($second.', NO-SUCH-PART ,'.$first.','.$second);

        $this->assertSame(['Zeta seat covers', 'Zeta mud flaps'], $names);
        $this->assertSame([], app(AccessoryService::class)->itemNames(null));
    }
}
