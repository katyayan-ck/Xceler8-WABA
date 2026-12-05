<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Iam;

use App\Http\Controllers\Controller;
use App\Models\IAM\Permission;
use App\Services\IAM\AccessMap;
use App\Services\IAM\AccessRuleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * IAM → RBAC → Access map (DEC-179, superadmin only): every admin route with the permissions its code checks, and the
 * rule that overrides them at runtime (any one of the chosen permissions opens it). Writes go through
 * `AccessRuleService` (DEC-177): it validates the route and the permissions; a rule never opens a screen to everyone.
 */
final class AccessMapController extends Controller
{
    /** The access map: admin routes, their code defaults and their rules. */
    public function index(AccessMap $map): View
    {
        $this->gate();

        return view('admin.iam.access-map.index', [
            'title' => __('iam.access_map.title'),
            'routes' => $map->adminRoutes(),
            'permissions' => Permission::query()->orderBy('name')->get(['name', 'description'])
                ->mapWithKeys(fn (Permission $p) => [(string) $p->name => $p->name.($p->description ? ' — '.$p->description : '')])->all(),
        ]);
    }

    /** Create or replace a route's rule (the service validates; errors return to the form). */
    public function save(Request $request, AccessRuleService $rules): RedirectResponse
    {
        $this->gate();
        $route = (string) $request->input('route_name');
        $rules->set($route, (array) $request->input('permissions', []), $request->input('note'));

        return redirect()->route('iam.access-map.index')->with('success', __('iam.flash.access_rule_saved', ['route' => $route]));
    }

    /** Reset a route to the code's own check (the rule is deactivated; its history stays in the audit log). */
    public function reset(Request $request, AccessRuleService $rules): RedirectResponse
    {
        $this->gate();
        $route = (string) $request->input('route_name');
        $rules->reset($route);

        return redirect()->route('iam.access-map.index')->with('success', __('iam.flash.access_rule_reset', ['route' => $route]));
    }

    private function gate(): void
    {
        if (! backpack_user()?->isSuperAdmin()) {
            abort(403, 'Only a superadmin can change the access map.');
        }
    }
}
