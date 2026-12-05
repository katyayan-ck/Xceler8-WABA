<?php

namespace App\Http\Controllers\Admin\Org\Vertical;

use App\Models\Admin\Vertical;
use App\Services\Org\VerticalService;
use App\Support\Ui\RowAction;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Http\Controllers\Operations\CreateOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\DeleteOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;
use Illuminate\Http\Request;

/** Foundation → Vertical: list / form screens over VerticalService (DEC-050). */
class VerticalCrudController extends CrudController
{
    use CreateOperation;
    use DeleteOperation;
    use ListOperation {
        search as traitSearch;
        showDetailsRow as traitShowDetailsRow;
    }
    use UpdateOperation;

    /** Inject the services this controller uses. */
    public function __construct(private VerticalService $verticals)
    {
        parent::__construct();
    }

    /** The vertical list data for the grid (Backpack search). */
    public function search()
    {
        $this->authorizeActivity('vw');

        return $this->traitSearch();
    }

    /** The expandable detail row of one vertical in the list (needs the manage permission). */
    public function showDetailsRow($id)
    {
        $this->authorizeActivity('vw');

        return $this->traitShowDetailsRow($id);
    }

    /** Backpack set-up of the vertical screens: model, route and entity names. */
    public function setup()
    {
        CRUD::setModel(Vertical::class);
        CRUD::setRoute(config('backpack.base.route_prefix').'/org/vertical');
        CRUD::setEntityNameStrings('vertical', 'verticals');
    }

    protected function setupListOperation()
    {
        $this->authorizeActivity('vw');

        $this->crud->setListView('admin.org.vertical.list');
    }

    /** The vertical list screen. */
    public function index()
    {
        $this->authorizeActivity('vw');

        $this->crud->setListView('admin.org.vertical.list');

        $verticals = Vertical::select([
            'id',
            'code',
            'vert_code',
            'name',
            'description',
            'is_active',
        ])->orderBy('id', 'desc')->get();

        $gridData = $verticals->map(function ($vertical, $index) {
            $mapped = $vertical->toArray();
            $mapped['serial_no'] = $index + 1;
            $mapped['is_active'] = $vertical->is_active ? 'Active' : 'Inactive';

            $imageUrl = $vertical->getFirstMediaUrl('vertical_image');
            $mapped['image'] = $imageUrl
                ? '<img src="'.$imageUrl.'" style="height:36px;width:36px;object-fit:cover;border-radius:6px;">'
                : '<span class="text-muted">—</span>';

            $editUrl = backpack_url("org/vertical/{$vertical->id}/edit");

            $mapped['action'] = RowAction::group(RowAction::link('edit', $editUrl));   // DEC-118

            return $mapped;
        })->values();

        return view('admin.org.vertical.list', [
            'title' => 'All Verticals',
            'gridConfig' => [
                'columns' => [
                    ['field' => 'serial_no',    'headerName' => 'S.No.'],
                    ['field' => 'image',        'headerName' => 'Image'],
                    ['field' => 'code',         'headerName' => 'Code'],
                    ['field' => 'vert_code',    'headerName' => 'Vertical Code'],
                    ['field' => 'name',         'headerName' => 'Vertical Name'],
                    ['field' => 'description',  'headerName' => 'Description'],
                    ['field' => 'is_active',    'headerName' => 'Is Active'],
                    ['field' => 'action',       'headerName' => 'Actions'],
                ],
                'data' => $gridData,
            ],
        ]);
    }

    /** The new-vertical form. */
    public function create()
    {
        $this->authorizeActivity('cr');

        // Updated view reference
        $this->crud->setCreateView('admin.org.vertical.form');

        return view('admin.org.vertical.form', [
            'title' => 'Add New Vertical',
        ]);
    }

    /** The edit form of one vertical. */
    public function edit($id)
    {
        $this->authorizeActivity('ed');

        // Updated view reference
        $this->crud->setEditView('admin.org.vertical.form');

        $vertical = Vertical::findOrFail($id);

        return view('admin.org.vertical.form', [
            'title' => 'Edit Vertical - '.$vertical->name,
            'vertical' => $vertical,
        ]);
    }

    /** Create through VerticalService, the only write path (DEC-050/052). */
    public function store(Request $request)
    {
        $this->authorizeActivity('cr');

        $this->verticals->create($request->all());

        \Alert::success(__('org.flash.vertical_created_successfully'))->flash();

        return redirect(backpack_url('org/vertical'));
    }

    /** Update through VerticalService (validation and business rules raise field errors). */
    public function update(Request $request, $id)
    {
        $this->authorizeActivity('ed');

        $this->verticals->update(Vertical::findOrFail($id), $request->all());

        \Alert::success(__('org.flash.vertical_updated_successfully'))->flash();

        return redirect(backpack_url('org/vertical'));
    }

    /** Delete one vertical. */
    public function destroy($id)
    {
        $this->authorizeActivity('dl');

        return $this->crud->delete($id);
    }

    /**
     * DEC-151 #2 (owner 13-10): this screen checks its own codes — `org.vert.vw` list / details, `.cr` add, `.ed` edit,
     * `.dl` delete (it used `org.entity.mg` for everything).
     */
    private function authorizeActivity(string $activity): void
    {
        if (! backpack_user()->can('org.vert.'.$activity)) {
            abort(403, 'Unauthorized. You do not have permission to perform this action.');
        }
    }
}
