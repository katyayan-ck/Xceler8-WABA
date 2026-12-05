<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Services\Platform\Postal\PostalService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * DEC-198 (owner 19-10): PostalService is the one source for PIN look-ups — India Post, cached per PIN; an unknown PIN
 * and an outage are told apart; the sales screens' endpoint answers in the India Post shape for permitted users only.
 */
class PostalServiceTest extends TestCase
{
    use DatabaseTransactions;

    private const PIN = '334001';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::forget('postal.pin.'.self::PIN);
        Cache::forget('postal.pin.999999');
    }

    private function fakeIndiaPost(): void
    {
        Http::fake([
            '*/pincode/'.self::PIN => Http::response([['Status' => 'Success', 'PostOffice' => [
                ['Name' => 'Bikaner H.O', 'BranchType' => 'Head Post Office', 'DeliveryStatus' => 'Delivery', 'Block' => 'Bikaner', 'District' => 'Bikaner', 'State' => 'Rajasthan', 'Country' => 'India'],
                ['Name' => 'Gangashahar', 'BranchType' => 'Sub Post Office', 'DeliveryStatus' => 'Delivery', 'Block' => 'NA', 'District' => 'Bikaner', 'State' => 'Rajasthan', 'Country' => 'India'],
            ]]]),
            '*/pincode/999999' => Http::response([['Status' => 'Error', 'PostOffice' => null]]),
            '*/pincode/111111' => Http::response('down', 503),
        ]);
    }

    public function test_a_pin_resolves_once_and_is_served_from_the_cache_after(): void
    {
        $this->fakeIndiaPost();
        $postal = app(PostalService::class);

        $first = $postal->lookup(' 334 001 ');
        $again = $postal->lookup(self::PIN);

        $this->assertTrue($first->ok);
        $this->assertSame(['Bikaner H.O', 'Gangashahar'], $first->data['vpos']);
        $this->assertSame(['Bikaner'], $first->data['tehsils'], 'a block of NA falls back to the district');
        $this->assertSame(['Rajasthan'], $first->data['states']);
        $this->assertEquals($first->data, $again->data);
        Http::assertSentCount(1);
    }

    /** BUG-343: India Post resets connections that carry Guzzle's default user agent — the look-up sends its own. */
    public function test_the_look_up_does_not_send_the_default_guzzle_user_agent(): void
    {
        $this->fakeIndiaPost();

        $this->assertTrue(app(PostalService::class)->lookup(self::PIN)->ok);

        Http::assertSent(fn ($request) => $request->hasHeader('User-Agent')
            && ! str_contains(strtolower(implode(' ', $request->header('User-Agent'))), 'guzzle'));
    }

    public function test_bad_unknown_and_unreachable_pins_are_told_apart(): void
    {
        $this->fakeIndiaPost();
        $postal = app(PostalService::class);

        $this->assertSame('INVALID', $postal->lookup('12345')->code);
        $this->assertSame('NOT_FOUND', $postal->lookup('999999')->code);
        $this->assertSame('UNAVAILABLE', $postal->lookup('111111')->code);
        $this->assertSame('Error', $postal->indiaPostShape('999999')[0]['Status']);
    }

    public function test_the_screens_endpoint_answers_in_the_india_post_shape_for_sales_users_only(): void
    {
        $this->fakeIndiaPost();
        $admin = User::whereHas('roles', fn ($q) => $q->where('name', 'superadmin'))->firstOrFail();
        $outsider = User::query()->whereDoesntHave('roles', fn ($q) => $q->where('name', 'superadmin'))->get()
            ->first(fn (User $u) => ! $u->canAny(['sls.enqr.vw', 'sls.quot.vw', 'sls.bkng.vw']));

        $this->actingAs($admin, backpack_guard_name())->getJson(route('utils.postal.lookup', self::PIN))
            ->assertOk()->assertJsonPath('0.Status', 'Success')->assertJsonPath('0.PostOffice.0.State', 'Rajasthan');

        if ($outsider === null) {
            $this->markTestSkipped('Every test user can view sales records.');
        }
        $denied = $this->actingAs($outsider, backpack_guard_name())->getJson(route('utils.postal.lookup', self::PIN));
        $this->assertContains($denied->status(), [401, 403], 'not a sales user: refused');
    }
}
