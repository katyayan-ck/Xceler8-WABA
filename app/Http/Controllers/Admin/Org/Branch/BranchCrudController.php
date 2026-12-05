<?php

namespace App\Http\Controllers\Admin\Org\Branch;

use App\Models\Admin\Branch;
use App\Services\Org\BranchService;
use App\Support\Ui\RowAction;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Http\Controllers\Operations\CreateOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\DeleteOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;
use Illuminate\Http\Request;

/** Foundation → Branch: list / form screens over BranchService (DEC-050); gated by `org.brch.*` (DEC-151 #2). */
class BranchCrudController extends CrudController
{
    use CreateOperation;
    use DeleteOperation;
    use ListOperation {
        search as traitSearch;
        showDetailsRow as traitShowDetailsRow;
    }
    use UpdateOperation;

    /** Inject the services this controller uses. */
    public function __construct(private BranchService $branches)
    {
        parent::__construct();
    }

    /** The branch list data for the grid (Backpack search). */
    public function search()
    {
        $this->authorizeActivity('vw');

        return $this->traitSearch();
    }

    /** The expandable detail row of one branch in the list (needs the manage permission). */
    public function showDetailsRow($id)
    {
        $this->authorizeActivity('vw');

        return $this->traitShowDetailsRow($id);
    }

    /** Backpack set-up of the branch screens: model, route and entity names. */
    public function setup()
    {
        CRUD::setModel(Branch::class);
        CRUD::setRoute(config('backpack.base.route_prefix').'/org/branch');
        CRUD::setEntityNameStrings('branch', 'branches');
    }

    protected function setupListOperation()
    {
        $this->authorizeActivity('vw');

        $this->crud->setListView('admin.org.branch.list');
    }

    /** The branch list screen. */
    public function index()
    {
        $this->authorizeActivity('vw');

        $this->crud->setListView('admin.org.branch.list');

        $branches = Branch::select([
            'id',
            'code',
            'name',
            'description',
            'phone',
            'email',
            'address',
            'city',
            'pincode',
            'latitude',
            'longitude',
            'is_head_office',
            'is_active',
        ])->orderBy('id', 'desc')->get();

        $gridData = $branches->map(function ($branch, $index) {
            $mapped = $branch->toArray();
            $mapped['serial_no'] = $index + 1;

            $mapped['is_active'] = $branch->is_active ? 'Active' : 'Inactive';
            $mapped['is_head_office'] = $branch->is_head_office ? 'Yes' : 'No';

            $imageUrl = $branch->getFirstMediaUrl('branch_image');
            $mapped['image'] = $imageUrl
                ? '<img src="'.$imageUrl.'" style="height:36px;width:36px;object-fit:cover;border-radius:6px;">'
                : '<span class="text-muted">—</span>';

            $editUrl = backpack_url("org/branch/{$branch->code}/edit");

            $mapped['action'] = RowAction::group(RowAction::link('edit', $editUrl));   // DEC-118

            return $mapped;
        })->values();

        return view('admin.org.branch.list', [
            'title' => 'All Branches',
            'gridConfig' => [
                'columns' => [
                    ['field' => 'serial_no', 'headerName' => 'S.No.'],
                    ['field' => 'image', 'headerName' => 'Image'],
                    ['field' => 'code', 'headerName' => 'Code'],
                    ['field' => 'name', 'headerName' => 'Branch Name'],
                    ['field' => 'description', 'headerName' => 'Description'],
                    ['field' => 'phone', 'headerName' => 'Phone'],
                    ['field' => 'email', 'headerName' => 'Email'],
                    ['field' => 'address', 'headerName' => 'Address'],
                    ['field' => 'city', 'headerName' => 'City'],
                    ['field' => 'pincode', 'headerName' => 'Pincode'],
                    ['field' => 'latitude', 'headerName' => 'Latitude'],
                    ['field' => 'longitude', 'headerName' => 'Longitude'],
                    ['field' => 'is_head_office', 'headerName' => 'Head Office'],
                    ['field' => 'is_active', 'headerName' => 'Is Active'],
                    ['field' => 'action', 'headerName' => 'Actions'],
                ],
                'data' => $gridData,
            ],
        ]);
    }

    /** Update through BranchService (validation and business rules raise field errors). */
    public function update(Request $request, $code)
    {
        $this->authorizeActivity('ed');

        $this->branches->update(Branch::where('code', $code)->firstOrFail(), $request->all());

        \Alert::success(__('org.flash.branch_updated_successfully'))->flash();

        return redirect(backpack_url('org/branch'));
    }

    /** The new-branch form. */
    public function create()
    {
        $this->authorizeActivity('cr');

        $headOffice = Branch::where('is_head_office', true)->first();

        // Updated view reference
        $this->crud->setCreateView('admin.org.branch.form');

        return view('admin.org.branch.form', [
            'title' => 'Add New Branch',
            'headOffice' => $headOffice,
        ]);
    }

    /** The edit form of one branch. */
    public function edit($code)
    {
        $this->authorizeActivity('ed');

        // Updated view reference
        $this->crud->setEditView('admin.org.branch.form');

        $branch = Branch::where('code', $code)->firstOrFail();

        return view('admin.org.branch.form', [
            'title' => 'Edit Branch - '.$branch->name,
            'branch' => $branch,
            'headOffice' => Branch::where('is_head_office', true)->first(),
        ]);
    }

    /** Create through BranchService, the only write path (DEC-050/052). */
    public function store(Request $request)
    {
        $this->authorizeActivity('cr');

        $this->branches->create($request->all());

        \Alert::success(__('org.flash.branch_created_successfully'))->flash();

        return redirect(backpack_url('org/branch'));
    }

    /** Delete one branch. */
    public function destroy($id)
    {
        $this->authorizeActivity('dl');

        return $this->crud->delete($id);
    }

    /**
     * DEC-151 #2 (owner 13-10): this screen checks its own codes — `org.brch.vw` list / details, `.cr` add, `.ed` edit,
     * `.dl` delete (it used `org.entity.mg` for everything).
     */
    private function authorizeActivity(string $activity): void
    {
        if (! backpack_user()->can('org.brch.'.$activity)) {
            abort(403, 'Unauthorized. You do not have permission to perform this action.');
        }
    }
}
