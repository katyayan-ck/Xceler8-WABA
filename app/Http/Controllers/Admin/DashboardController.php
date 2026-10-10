<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\OrgService;
use Illuminate\View\View;

/**
 * Lite edition dashboard (DEC-120, owner 08-10): plain and simple, one block with the signed-in user's own details.
 * No widgets, numbers or charts.
 */
class DashboardController extends Controller
{
    /** The dashboard (needs `sys.dash.vw`): who is signed in. */
    public function index(): View
    {
        $user = backpack_user();
        abort_unless($user, 403);
        if (! $user->can('sys.dash.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view the dashboard.');
        }

        $employee = $user->employee;
        $org = fn (?string $code, callable $name): ?string => $code ? $name($code) : null;

        return view('admin.dashboard.index', [
            'title' => 'Dashboard',
            'user' => $user,
            'details' => array_filter([
                'Username' => $user->username,
                'User type' => $user->user_type,
                'Designation' => $user->primary_designation,
                'Employee code' => $employee?->getAttribute('code'),
                'Mile ID' => $employee?->getAttribute('mile_id'),
                'Branch' => $org($employee?->getAttribute('primary_branch_code'), OrgService::branchName(...)),
                'Location' => $org($employee?->getAttribute('primary_loc_code'), OrgService::locationName(...)),
                'Department' => $org($employee?->getAttribute('primary_dept_code'), OrgService::departmentName(...)),
                'Division' => $org($employee?->getAttribute('primary_div_code'), OrgService::divisionName(...)),
                'Mobile' => $user->primary_mobile,
                'Email' => $user->primary_email ?: $user->email,
                'Role' => $user->roles->pluck('name')->implode(', '),
            ], fn ($value) => $value !== null && $value !== ''),
        ]);
    }
}
