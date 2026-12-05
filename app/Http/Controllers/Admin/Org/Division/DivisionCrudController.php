<?php

namespace App\Http\Controllers\Admin\Org\Division;

use App\Models\Admin\Department;
use App\Models\Admin\Division;
use App\Services\Org\DivisionService;
use App\Support\Ui\RowAction;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Http\Controllers\Operations\CreateOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\DeleteOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;
use Illuminate\Http\Request;

/** Foundation → Division: list / form screens over DivisionService (DEC-050). */
class DivisionCrudController extends CrudController
{
    use CreateOperation;
    use DeleteOperation;
    use ListOperation {
        search as traitSearch;
        showDetailsRow as traitShowDetailsRow;
    }
    use UpdateOperation;

    /** Inject the services this controller uses. */
    public function __construct(private DivisionService $divisions)
    {
        parent::__construct();
    }

    /** The division list data for the grid (Backpack search). */
    public function search()
    {
        $this->authorizeActivity('vw');

        return $this->traitSearch();
    }

    /** The expandable detail row of one division in the list (needs the manage permission). */
    public function showDetailsRow($id)
    {
        $this->authorizeActivity('vw');

        return $this->traitShowDetailsRow($id);
    }

    /** Backpack set-up of the division screens: model, route and entity names. */
    public function setup()
    {
        CRUD::setModel(Division::class);
        CRUD::setRoute(config('backpack.base.route_prefix').'/org/division');
        CRUD::setEntityNameStrings('division', 'divisions');
    }

    protected function setupListOperation()
    {
        $this->authorizeActivity('vw');

        $this->crud->setListView('admin.org.division.list');
    }

    /** The division list screen. */
    public function index()
    {
        $this->authorizeActivity('vw');

        $this->crud->setListView('admin.org.division.list');

        $divisions = Division::with('department')
            ->select([
                'id',
                'dept_code',
                'code',
                'name',
                'description',
                'is_active',
            ])
            ->orderBy('id', 'desc')
            ->get();

        $gridData = $divisions->map(function ($division, $index) {
            $mapped = $division->toArray();
            $mapped['serial_no'] = $index + 1;
            $mapped['is_active'] = $division->is_active ? 'Active' : 'Inactive';

            $mapped['department'] = $division->department->name ?? '—';

            $imageUrl = $division->getFirstMediaUrl('division_image');
            $mapped['image'] = $imageUrl
                ? '<img src="'.$imageUrl.'" style="height:36px;width:36px;object-fit:cover;border-radius:6px;">'
                : '<span class="text-muted">—</span>';

            $editUrl = backpack_url("org/division/{$division->id}/edit");

            $mapped['action'] = RowAction::group(RowAction::link('edit', $editUrl));   // DEC-118

            return $mapped;
        })->values();

        return view('admin.org.division.list', [
            'title' => 'All Divisions',
            'gridConfig' => [
                'columns' => [
                    ['field' => 'serial_no',     'headerName' => 'S.No.'],
                    ['field' => 'image',         'headerName' => 'Image'],
                    ['field' => 'dept_code',    'headerName' => 'Department'],
                    ['field' => 'code',          'headerName' => 'Code'],
                    ['field' => 'name',          'headerName' => 'Division Name'],
                    ['field' => 'description',   'headerName' => 'Description'],
                    ['field' => 'is_active',     'headerName' => 'Is Active'],
                    ['field' => 'action',        'headerName' => 'Actions'],
                ],
                'data' => $gridData,
            ],
        ]);
    }

    /** The new-division form. */
    public function create()
    {
        $this->authorizeActivity('cr');

        // Updated view reference
        $this->crud->setCreateView('admin.org.division.form');

        return view('admin.org.division.form', [
            'title' => 'Add New Division',
            'departments' => Department::where('is_active', 1)
                ->orderBy('name')
                ->get(),
        ]);
    }

    /** The edit form of one division. */
    public function edit($id)
    {
        $this->authorizeActivity('ed');

        // Updated view reference
        $this->crud->setEditView('admin.org.division.form');

        $division = Division::with('department')->findOrFail($id);

        $departments = Department::where('is_active', 1)
            ->orWhere('code', $division->dept_code)
            ->orderBy('name')
            ->get();

        return view('admin.org.division.form', [
            'title' => 'Edit Division - '.$division->name,
            'division' => $division,
            'departments' => $departments,
        ]);
    }

    /** Create through DivisionService, the only write path (DEC-050/052). */
    public function store(Request $request)
    {
        $this->authorizeActivity('cr');

        $this->divisions->create($request->all());

        \Alert::success(__('org.flash.division_created_successfully'))->flash();

        return redirect(backpack_url('org/division'));
    }

    /** Update through DivisionService (validation and business rules raise field errors). */
    public function update(Request $request, $id)
    {
        $this->authorizeActivity('ed');

        $this->divisions->update(Division::findOrFail($id), $request->all());

        \Alert::success(__('org.flash.division_updated_successfully'))->flash();

        return redirect(backpack_url('org/division'));
    }

    /** Delete one division. */
    public function destroy($id)
    {
        $this->authorizeActivity('dl');

        return $this->crud->delete($id);
    }

    /**
     * DEC-151 #2 (owner 13-10): this screen checks its own codes — `org.divn.vw` list / details, `.cr` add, `.ed` edit,
     * `.dl` delete (it used `org.entity.mg` for everything).
     */
    private function authorizeActivity(string $activity): void
    {
        if (! backpack_user()->can('org.divn.'.$activity)) {
            abort(403, 'Unauthorized. You do not have permission to perform this action.');
        }
    }
}
