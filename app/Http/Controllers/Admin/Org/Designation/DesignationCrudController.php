<?php

namespace App\Http\Controllers\Admin\Org\Designation;

use App\Models\Admin\Designation;
use App\Services\IAM\PermissionTreeService;
use App\Services\Org\DesignationService;
use App\Support\Ui\RowAction;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Http\Controllers\Operations\CreateOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\DeleteOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Foundation → Designation: list / form screens over DesignationService, plus the permission tree (designations are the roles, DEC-018).
 */
class DesignationCrudController extends CrudController
{
    use CreateOperation;
    use DeleteOperation;
    use ListOperation {
        search as traitSearch;
        showDetailsRow as traitShowDetailsRow;
    }
    use UpdateOperation;

    /** Inject the services this controller uses. */
    public function __construct(
        private DesignationService $designations,
        private PermissionTreeService $permissionTree,
    ) {
        parent::__construct();
    }

    /** The designation list data for the grid (Backpack search). */
    public function search()
    {
        $this->authorizeActivity('vw');

        return $this->traitSearch();
    }

    /** The expandable detail row of one designation in the list (needs the manage permission). */
    public function showDetailsRow($id)
    {
        $this->authorizeActivity('vw');

        return $this->traitShowDetailsRow($id);
    }

    /** Backpack set-up of the designation screens: model, route and entity names. */
    public function setup()
    {
        CRUD::setModel(Designation::class);
        CRUD::setRoute(config('backpack.base.route_prefix').'/org/designation');
        CRUD::setEntityNameStrings('designation', 'designations');
    }

    protected function setupListOperation()
    {
        $this->authorizeActivity('vw');

        $this->crud->setListView('admin.org.designation.list');
    }

    /** The designation list screen. */
    public function index()
    {
        $this->authorizeActivity('vw');

        $this->crud->setListView('admin.org.designation.list');

        $designations = Designation::with('parentDesignation')
            ->select([
                'id', 'code', 'name', 'description', 'rank', 'is_top_mgmt', 'parent_desig_code', 'is_active',
            ])
            ->orderBy('id', 'desc')
            ->get();

        $gridData = $designations->map(function ($desig, $index) {
            $mapped = $desig->toArray();

            $mapped['serial_no'] = $index + 1;
            $mapped['is_active'] = $desig->is_active ? 'Active' : 'Inactive';
            $mapped['is_top_mgmt'] = $desig->is_top_mgmt ? 'Yes' : 'No';

            $rankMap = [1 => 'A', 2 => 'B', 3 => 'C', 4 => 'D', 5 => 'E'];
            $mapped['rank'] = $rankMap[$desig->rank] ?? '-';
            $mapped['reports_to'] = $desig->parentDesignation->name ?? '-';

            $imageUrl = $desig->getFirstMediaUrl('designation_image');
            $mapped['image'] = $imageUrl
                ? '<img src="'.$imageUrl.'" style="height:36px;width:36px;object-fit:cover;border-radius:6px;">'
                : '<span class="text-muted">—</span>';

            $editUrl = backpack_url("org/designation/{$desig->id}/edit");
            $mapped['action'] = RowAction::group(RowAction::link('edit', $editUrl));   // DEC-118

            return $mapped;
        })->values();

        return view('admin.org.designation.list', [
            'title' => 'All Designations',
            'gridConfig' => [
                'columns' => [
                    ['field' => 'serial_no', 'headerName' => 'S.No.'],
                    ['field' => 'image', 'headerName' => 'Image'],
                    ['field' => 'code', 'headerName' => 'Code'],
                    ['field' => 'name', 'headerName' => 'Designation Name'],
                    ['field' => 'description', 'headerName' => 'Description'],
                    ['field' => 'rank', 'headerName' => 'Rank'],
                    ['field' => 'parent_desig_code', 'headerName' => 'Reports To'],
                    ['field' => 'is_top_mgmt', 'headerName' => 'Top Management'],
                    ['field' => 'is_active', 'headerName' => 'Is Active'],
                    ['field' => 'action', 'headerName' => 'Actions'],
                ],
                'data' => $gridData,
            ],
        ]);
    }

    /** The new-designation form. */
    public function create()
    {
        $this->authorizeActivity('cr');

        // Updated view reference; DEC-174: the permission + menu trees on create for users who may also edit designations
        return view('admin.org.designation.form', [
            'title' => 'Add New Designation',
            'designations' => Designation::orderBy('name')->get(),
        ] + (backpack_user()->can('org.desg.ed') ? ['permissionTree' => $this->permissionTree->buildTree()] : []));
    }

    /** The edit form of one designation. */
    public function edit($id)
    {
        $this->authorizeActivity('ed');

        // Updated view reference
        $this->crud->setEditView('admin.org.designation.form');

        $designation = Designation::findOrFail($id);

        return view('admin.org.designation.form', [
            'title' => 'Edit Designation - '.$designation->name,
            'designation' => $designation,
            'designations' => Designation::orderBy('name')->get(),
            'permissionTree' => $this->permissionTree->buildTree(),
            'assignedPermissions' => $this->designations->currentPermissionCodes($designation),
        ]);
    }

    /** Create through DesignationService, the only write path (DEC-050/052). */
    public function store(Request $request)
    {
        $this->authorizeActivity('cr');

        $designation = $this->designations->create($request->except('permissions'));
        // DEC-174: permissions ticked on the create form (only for users who may edit designations)
        if ($request->has('permissions') && backpack_user()->can('org.desg.ed')) {
            $request->validate(['permissions.*' => ['string', Rule::exists(config('permission.table_names.permissions'), 'name')->where('guard_name', 'web')]]);
            /** @var Designation $designation */
            $this->designations->syncPermissions($designation, (array) $request->input('permissions', []));
        }

        \Alert::success(__('org.flash.designation_created_successfully'))->flash();

        return redirect(backpack_url('org/designation'));
    }

    /** Update through DesignationService (validation and business rules raise field errors). */
    public function update(Request $request, $id)
    {
        $this->authorizeActivity('ed');

        $this->designations->update(Designation::findOrFail($id), $request->all());

        \Alert::success(__('org.flash.designation_updated_successfully'))->flash();

        return redirect(backpack_url('org/designation'));
    }

    /** Save the designation's permissions from the tree (only existing web-guard permissions, BUG-235). */
    public function updatePermissions(Request $request, $id)
    {
        $this->authorizeActivity('ed');

        $request->validate([
            'permissions' => ['array'],
            // BUG-235: an unknown code was a 500 from Spatie; only existing web-guard permissions may be granted
            'permissions.*' => ['string', Rule::exists(config('permission.table_names.permissions'), 'name')->where('guard_name', 'web')],
        ]);

        $designation = Designation::findOrFail($id);
        $this->designations->syncPermissions($designation, $request->input('permissions', []));

        return response()->json([
            'message' => "Permissions updated for '{$designation->name}'.",
            'permissions' => $this->designations->currentPermissionCodes($designation),
        ]);
    }

    /** Delete one designation. */
    public function destroy($id)
    {
        $this->authorizeActivity('dl');

        return $this->crud->delete($id);
    }

    /**
     * DEC-151 #2 (owner 13-10): this screen checks its own codes — `org.desg.vw` list / details, `.cr` add, `.ed` edit,
     * `.dl` delete (it used `org.entity.mg` for everything).
     */
    private function authorizeActivity(string $activity): void
    {
        if (! backpack_user()->can('org.desg.'.$activity)) {
            abort(403, 'Unauthorized. You do not have permission to perform this action.');
        }
    }
}
