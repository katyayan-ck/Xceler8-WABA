<?php

namespace Tests\Feature\IAM;

use App\Models\IAM\AccessRule;
use App\Models\User;
use App\Services\IAM\AccessMap;
use App\Services\IAM\AccessRuleService;
use App\Services\IAM\Menu\MenuService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use OwenIt\Auditing\Models\Audit;
use Tests\TestCase;

/**
 * DEC-179: the access map changes which permissions open an admin route at runtime — tighten, loosen, reset — the
 * action's own check follows, the menu follows, writes go through the service (validated) and are audited, and only a
 * superadmin manages it.
 */
class AccessMapTest extends TestCase
{
    use DatabaseTransactions;

    private const ROUTE = 'org.branch.index';   // checks org.brch.vw in its action

    /** Auditing is off for console runs (`audit.console`, PHPUnit included); admin requests have it on (AuditTrailTest). */
    protected function setUp(): void
    {
        parent::setUp();
        config(['audit.console' => true]);
    }

    protected function tearDown(): void
    {
        app(AccessMap::class)->forget();
        parent::tearDown();
    }

    /** As DesignationCrudTest: log in on the backpack guard without changing the default guard (Spatie guard lookup). */
    private function as(User $user): static
    {
        $this->flushSession();   // one session per user (the web-session guard, DEC-107, binds a session to its user)
        $this->app['auth']->guard('backpack')->setUser($user);

        return $this;
    }

    private function userWith(string ...$permissions): User
    {
        $user = User::create(['username' => 'amap_'.uniqid(), 'password' => bcrypt('password'), 'user_type' => 'Emp', 'is_active' => 1]);
        $user->givePermissionTo($permissions);

        return $user->fresh();
    }

    private function superadmin(): User
    {
        return User::whereHas('roles', fn ($q) => $q->where('name', 'superadmin'))->firstOrFail();
    }

    public function test_the_code_default_is_found_and_applies_without_a_rule(): void
    {
        $this->assertSame(['org.brch.vw'], app(AccessMap::class)->defaultsFor(self::ROUTE));

        $this->as($this->userWith('org.brch.vw'))->get(backpack_url('org/branch'))->assertOk();
        $this->as($this->userWith('sls.bkng.vw'))->get(backpack_url('org/branch'))->assertForbidden();
    }

    /** BUG-323: a check made in a controller guard helper or a Backpack setup step is the route's default too. */
    public function test_checks_in_guard_helpers_and_backpack_setup_are_defaults(): void
    {
        $map = app(AccessMap::class);

        $this->assertSame(['utl.appr.ad'], $map->defaultsFor('utils.approvals.admin.rules'), '$this->gate()');
        $this->assertSame(['veh.seg.vw'], $map->defaultsFor('vehicle.segment.search'), 'setupListOperation()');
        $this->assertSame([], $map->defaultsFor('pricing.masters.index'), 'a code built at runtime stays unseen');
    }

    public function test_a_rule_loosens_tightens_and_resets(): void
    {
        $booking = $this->userWith('sls.bkng.vw');
        $branch = $this->userWith('org.brch.vw');
        $this->as($this->superadmin());
        app(AccessRuleService::class)->set(self::ROUTE, ['sls.bkng.vw'], 'branch list for booking staff');

        // loosen: the rule's permission opens the page, and the action's own org.brch.vw check passes for this request
        $this->as($booking)->get(backpack_url('org/branch'))->assertOk();
        // tighten / replace: holding only the old code is no longer enough
        $this->as($branch)->get(backpack_url('org/branch'))->assertForbidden();
        // the grant ends with the request: outside it the user still does not hold org.brch.vw
        $this->assertFalse($booking->can('org.brch.vw'));

        app(AccessRuleService::class)->reset(self::ROUTE);
        $this->as($booking)->get(backpack_url('org/branch'))->assertForbidden();
        $this->as($branch)->get(backpack_url('org/branch'))->assertOk();
    }

    public function test_the_menu_follows_a_rule(): void
    {
        $booking = $this->userWith('sls.bkng.vw');
        $titles = fn () => collect(app(MenuService::class)->links(app(MenuService::class)->visibleFor($booking)))->pluck('title')->all();
        $this->assertNotContains('Branch', $titles());

        app(AccessRuleService::class)->set(self::ROUTE, ['sls.bkng.vw']);

        $this->assertContains('Branch', $titles());
    }

    public function test_the_service_refuses_an_empty_unknown_or_non_admin_rule(): void
    {
        $service = app(AccessRuleService::class);
        foreach ([[self::ROUTE, []], [self::ROUTE, ['no.such.permission']], ['login', ['org.brch.vw']], ['no.such.route', ['org.brch.vw']]] as [$route, $codes]) {
            try {
                $service->set($route, $codes);
                $this->fail("{$route} with ".json_encode($codes).' was accepted');
            } catch (ValidationException) {
                $this->assertNull(app(AccessMap::class)->ruleFor($route));
            }
        }
    }

    public function test_only_a_superadmin_manages_the_map_and_every_change_is_audited(): void
    {
        $this->as($this->userWith('iam.rbac.vw'))->get(route('iam.access-map.index'))->assertForbidden();
        $this->post(route('iam.access-map.save'), ['route_name' => self::ROUTE, 'permissions' => ['sls.bkng.vw']])->assertForbidden();

        $this->as($this->superadmin())->get(route('iam.access-map.index'))->assertOk()->assertSee(self::ROUTE)->assertSee('org.brch.vw');
        $this->post(route('iam.access-map.save'), ['route_name' => self::ROUTE, 'permissions' => ['sls.bkng.vw', 'org.brch.vw'], 'note' => 'test'])
            ->assertRedirect(route('iam.access-map.index'));
        $rule = AccessRule::query()->where('route_name', self::ROUTE)->firstOrFail();
        $this->assertSame(['sls.bkng.vw', 'org.brch.vw'], $rule->permissions);
        $this->assertTrue(Audit::query()->where('auditable_type', AccessRule::class)->where('auditable_id', $rule->id)->exists());

        $this->post(route('iam.access-map.reset'), ['route_name' => self::ROUTE])->assertRedirect(route('iam.access-map.index'));
        $this->assertNull(app(AccessMap::class)->ruleFor(self::ROUTE));
    }
}
