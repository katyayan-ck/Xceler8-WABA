<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use ReflectionMethod;
use Tests\TestCase;

/**
 * W19c step 2 (DEC-097 item 3): admin routes carry their permission gate (`can:CODE` middleware) in the route file, in
 * addition to the in-action check. A gate must match the action's own check, guests are still sent to the login page,
 * and a user without the permission gets 403 until it is granted.
 */
class RouteGatesTest extends TestCase
{
    use DatabaseTransactions;

    public function test_every_action_with_a_fixed_permission_check_has_the_same_route_gate(): void
    {
        $missing = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $code = $this->inActionPermission($route);
            if ($code === null) {
                continue;
            }
            $gates = array_values(array_filter($route->gatherMiddleware(), fn ($m) => is_string($m) && str_starts_with($m, 'can:')));
            if ($gates !== ['can:'.$code]) {
                $missing[] = implode('|', $route->methods()).' '.$route->uri().' needs can:'.$code.' (has '.(implode(', ', $gates) ?: 'none').')';
            }
        }

        $this->assertSame([], $missing, 'add ->middleware(\'can:CODE\') in the route file (routes/backpack/{module}/{process}.php)');
    }

    public function test_a_gated_route_still_sends_guests_to_the_login_page(): void
    {
        $this->get(route('vehicle.segment.index'))->assertRedirect();
        $this->get(route('vehicle.segment.index'))->assertRedirectContains('login');
    }

    public function test_the_gate_denies_without_the_permission_and_lets_the_holder_through(): void
    {
        $user = User::where('is_active', 1)->get()
            ->first(fn (User $u) => ! $u->isSuperAdmin() && $u->can('sys.dash.vw') && ! $u->can('veh.seg.vw'));
        if (! $user) {
            $this->markTestSkipped('No active non-superadmin user without veh.seg.vw.');
        }

        $this->actingAs($user, 'backpack')->get(route('vehicle.segment.index'))->assertForbidden();

        $user->givePermissionTo('veh.seg.vw');
        $this->flushSession();
        $this->actingAs($user->fresh(), 'backpack')->get(route('vehicle.segment.index'))->assertOk();
    }

    /**
     * The permission code when the action's first statement is `if (! backpack_user()->can('CODE')) …`, else null.
     */
    private function inActionPermission(RoutingRoute $route): ?string
    {
        $uses = $route->getAction()['uses'] ?? null;
        if (! is_string($uses) || ! str_contains($uses, '@') || ! str_starts_with($route->uri(), 'admin')) {
            return null;
        }
        [$class, $method] = explode('@', $uses);
        if (! method_exists($class, $method)) {
            return null;
        }
        $ref = new ReflectionMethod($class, $method);
        $lines = array_slice(file((string) $ref->getFileName()), $ref->getStartLine() - 1, 14);
        $body = implode('', $lines);
        $first = trim(substr($body, (int) strpos($body, '{') + 1, 400));

        return preg_match('/^(?:\/\/[^\n]*\n\s*)*if\s*\(\s*!\s*backpack_user\(\)\s*(?:\?->|->)\s*can\(\s*\'([A-Za-z0-9_.]+)\'\s*\)\s*\)/', $first, $m)
            ? $m[1] : null;
    }
}
