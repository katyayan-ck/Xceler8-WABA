<?php

namespace Tests\Feature\Vehicle;

use App\Models\User;
use App\Models\Vehicle\Segment;
use App\Services\Vehicle\SegmentService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * DEC-270: each segment holds the WhatsApp phone number id of its Sales, Service and Insurance teams, and
 * waba_id($segment, SLS|SRV|INS) returns it.
 */
class SegmentWabaIdTest extends TestCase
{
    use DatabaseTransactions;

    private function aSegment(): Segment
    {
        return Segment::query()->firstOrFail();
    }

    public function test_waba_id_returns_each_teams_id_for_a_segment(): void
    {
        $segment = $this->aSegment();
        app(SegmentService::class)->update($segment, [
            'sales_waba_id' => ' 109876543210123 ',
            'service_waba_id' => 'SRV12345',
            'insurance_waba_id' => '',
        ]);

        $this->assertSame('109876543210123', waba_id($segment->code, 'SLS'));
        $this->assertSame('SRV12345', waba_id(strtolower($segment->code), 'srv'));
        $this->assertNull(waba_id($segment->code, 'INS'));
        $this->assertNull($segment->fresh()->insurance_waba_id);
    }

    public function test_unknown_or_blank_segment_returns_null(): void
    {
        $this->assertNull(waba_id('NO-SUCH', 'SLS'));
        $this->assertNull(waba_id(null, 'SLS'));
        $this->assertNull(waba_id('  ', 'INS'));
    }

    public function test_unknown_team_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        waba_id($this->aSegment()->code, 'HR');
    }

    public function test_the_segment_screens_show_and_save_the_ids(): void
    {
        $segment = $this->aSegment();
        $user = User::create(['username' => 'seg_'.uniqid(), 'password' => bcrypt('password'), 'user_type' => 'Emp', 'is_active' => 1]);
        foreach (['veh.seg.vw', 'veh.seg.ed', 'veh.seg.cr'] as $p) {
            $user->givePermissionTo(Permission::findOrCreate($p, 'web'));
        }
        $this->actingAs($user->fresh(), 'backpack');

        $this->get(backpack_url('vehicle/segment'))->assertOk()->assertSee(__('vehicle.fields.sales_waba_id'));
        $this->get(backpack_url('vehicle/segment/create'))->assertOk()->assertSee('name="insurance_waba_id"', false);
        $this->get(backpack_url("vehicle/segment/{$segment->id}/edit"))->assertOk()->assertSee('name="service_waba_id"', false);

        $this->put(backpack_url("vehicle/segment/{$segment->id}"), [
            'name' => $segment->name, 'is_active' => $segment->is_active ? 1 : 0,
            'sales_waba_id' => 'ABC123', 'service_waba_id' => '', 'insurance_waba_id' => '777',
        ])->assertRedirect();
        $this->assertSame('ABC123', waba_id($segment->code, 'SLS'));
        $this->assertSame('777', waba_id($segment->code, 'INS'));
    }

    public function test_ids_must_be_letters_and_digits_up_to_15(): void
    {
        $service = app(SegmentService::class);
        $segment = $this->aSegment();

        foreach (['1234567890123456', '12345-678', '+91 98765'] as $bad) {
            try {
                $service->update($segment, ['sales_waba_id' => $bad]);
                $this->fail("'{$bad}' was accepted");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('sales_waba_id', $e->errors());
            }
        }
    }
}
