<?php

namespace Tests\Feature\IAM;

use App\Models\IAM\DeviceSession;
use App\Models\User;
use App\Services\IAM\AccessMap;
use App\Services\IAM\AccessRuleService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * DEC-179 phase 2: an access rule applies to an authenticated API route the same way as to an admin route — the
 * route's `permission:` gate is read as its default, a rule loosens or tightens it, and a reset restores the code's gate.
 */
class AccessMapApiTest extends TestCase
{
    use DatabaseTransactions;

    private const ROUTE = 'api.settings.index';   // permission:utl.settings.mg

    protected function tearDown(): void
    {
        app(AccessMap::class)->forget();
        parent::tearDown();
    }

    /** @return array{Authorization: string} a device-bound token for a new user holding the permissions */
    private function headers(string ...$permissions): array
    {
        $user = User::create(['username' => 'amapi_'.uniqid(), 'password' => bcrypt('password'), 'user_type' => 'Emp', 'is_active' => 1]);
        $user->givePermissionTo($permissions);
        $device = 'zq-'.uniqid();
        DeviceSession::query()->create(['user_id' => $user->id, 'device_id' => $device, 'device_name' => 'test', 'platform' => 'android', 'last_active_at' => now()]);

        return ['Authorization' => 'Bearer '.$user->createToken('test', ['device_id:'.$device])->plainTextToken];
    }

    /**
     * One fresh request per token: the test app keeps resolved guards and the default guard `auth:sanctum` switched to,
     * so reset both — as in production, the access rule runs while the default guard is still `web`.
     *
     * @param  array{Authorization: string}  $headers
     */
    private function settings(array $headers): TestResponse
    {
        $this->app['auth']->shouldUse('web');
        $this->app['auth']->forgetGuards();

        return $this->getJson('/api/v1/system-settings', $headers);
    }

    private function superadmin(): User
    {
        return User::whereHas('roles', fn ($q) => $q->where('name', 'superadmin'))->firstOrFail();
    }

    public function test_an_api_route_is_on_the_map_with_its_permission_gate_as_default(): void
    {
        $map = app(AccessMap::class);

        $this->assertTrue($map->isAdminRoute(self::ROUTE));
        $this->assertContains('utl.settings.mg', $map->defaultsFor(self::ROUTE));
        $this->assertContains(self::ROUTE, array_column($map->adminRoutes(), 'name'));
    }

    public function test_a_rule_loosens_tightens_and_resets_an_api_route(): void
    {
        $booking = $this->headers('sls.bkng.vw');
        $settings = $this->headers('utl.settings.mg');
        $this->settings($booking)->assertForbidden();
        $this->settings($settings)->assertOk();

        $this->app['auth']->guard('backpack')->setUser($this->superadmin());
        app(AccessRuleService::class)->set(self::ROUTE, ['sls.bkng.vw'], 'settings for booking staff');
        $this->settings($booking)->assertOk();
        $this->settings($settings)->assertForbidden();

        $this->app['auth']->guard('backpack')->setUser($this->superadmin());
        app(AccessRuleService::class)->reset(self::ROUTE);
        $this->settings($booking)->assertForbidden();
        $this->settings($settings)->assertOk();
    }
}
