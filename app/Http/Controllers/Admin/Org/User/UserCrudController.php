<?php

namespace App\Http\Controllers\Admin\Org\User;

use App\Models\Admin\Branch;
use App\Models\Admin\Department;
use App\Models\Admin\Designation;
use App\Models\Admin\Division;
use App\Models\Admin\Location;
use App\Models\Admin\PersonContact;
use App\Models\Admin\Vertical;
use App\Models\User;
use App\Models\Vehicle\Segment;
use App\Services\IAM\AccountLockService;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;

/**
 * Foundation → Users, lite edition (owner 10-10, to-do 1.23): a read-only paginated list of user accounts with their
 * designation, primary org codes, role and status. No create / edit / view / import / bulk / status actions; users
 * are managed in the main application (dev/admin). Gated by `org.user.vw`.
 */
class UserCrudController extends CrudController
{
    use ListOperation {
        search as traitSearch;
        showDetailsRow as traitShowDetailsRow;
    }

    /** The user list data for the grid (Backpack search) (needs `org.user.vw`). */
    public function search()
    {
        $this->authorizeView();

        return $this->traitSearch();
    }

    /** The expandable detail row of one user (needs `org.user.vw`). */
    public function showDetailsRow($id)
    {
        $this->authorizeView();

        return $this->traitShowDetailsRow($id);
    }

    /** Backpack set-up of the user list: model, route and entity names. */
    public function setup()
    {
        CRUD::setModel(User::class);
        CRUD::setRoute(config('backpack.base.route_prefix').'/org/user');
        CRUD::setEntityNameStrings('user', 'users');
    }

    /**
     * The user list screen. The org names live on the related Employee / contact rows, not on `users`, so the grid
     * rows are built here (one look-up map per master) instead of Backpack's default table.
     */
    public function index()
    {
        $this->authorizeView();

        $designations = Designation::pluck('name', 'code');
        $branches = Branch::pluck('name', 'code');
        $locations = Location::pluck('name', 'code');
        $departments = Department::pluck('name', 'code');
        $divisions = Division::pluck('name', 'code');
        $verticals = Vertical::pluck('name', 'code');
        $segments = Segment::pluck('name', 'code');

        $primaryMobiles = PersonContact::where('data_type', 'Mobile')->where('contact_type', 'Primary')
            ->pluck('contact_detail', 'person_code');
        $primaryEmails = PersonContact::where('data_type', 'Email')->where('contact_type', 'Primary')
            ->pluck('contact_detail', 'person_code');

        $users = User::with('employee', 'roles')->orderByDesc('id')->get();
        $lockedIds = array_flip(app(AccountLockService::class)->lockedUserIds());   // S4, DEC-100

        $gridData = $users->values()->map(function ($user, $index) use (
            $designations, $branches, $locations, $departments, $divisions, $verticals, $segments,
            $primaryMobiles, $primaryEmails, $lockedIds
        ) {
            $employee = $user->employee;

            return [
                'id' => $user->id,
                'serial_no' => $index + 1,
                'user_type' => $user->user_type,
                'username' => $user->username,
                'mobile' => $primaryMobiles->get($user->person_code) ?? '—',
                'email' => $primaryEmails->get($user->person_code) ?? '—',
                'designation' => $employee ? ($designations->get($employee->designation_code) ?? '—') : '—',
                'branch' => $employee ? ($branches->get($employee->primary_branch_code) ?? '—') : '—',
                'location' => $employee ? ($locations->get($employee->primary_loc_code) ?? '—') : '—',
                'department' => $employee ? ($departments->get($employee->primary_dept_code) ?? '—') : '—',
                'division' => $employee ? ($divisions->get($employee->primary_div_code) ?? '—') : '—',
                'vertical' => $employee ? ($verticals->get($employee->vertical_code) ?? '—') : '—',
                'segment' => $employee ? ($segments->get($employee->segment_code) ?? '—') : '—',
                'role' => $user->roles->pluck('name')->implode(', ') ?: '—',
                'is_active' => isset($lockedIds[$user->id]) ? 'Locked' : ($user->getAttribute('is_active') ? 'Active' : 'Inactive'),
            ];
        })->values();

        return view('admin.org.user.list', [
            'title' => 'All Users',
            'gridConfig' => [
                'columns' => [
                    ['field' => 'serial_no', 'headerName' => 'S.No.'],
                    ['field' => 'user_type', 'headerName' => 'User Type'],
                    ['field' => 'username', 'headerName' => 'Username'],
                    ['field' => 'mobile', 'headerName' => 'Mobile'],
                    ['field' => 'email', 'headerName' => 'Email'],
                    ['field' => 'designation', 'headerName' => 'Designation'],
                    ['field' => 'branch', 'headerName' => 'Branch'],
                    ['field' => 'location', 'headerName' => 'Location'],
                    ['field' => 'department', 'headerName' => 'Department'],
                    ['field' => 'division', 'headerName' => 'Division'],
                    ['field' => 'vertical', 'headerName' => 'Vertical'],
                    ['field' => 'segment', 'headerName' => 'Segment'],
                    ['field' => 'role', 'headerName' => 'Role'],
                    ['field' => 'is_active', 'headerName' => 'Status'],
                ],
                'data' => $gridData,
            ],
        ]);
    }

    private function authorizeView(): void
    {
        if (! backpack_user()->can('org.user.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view users.');
        }
    }
}
