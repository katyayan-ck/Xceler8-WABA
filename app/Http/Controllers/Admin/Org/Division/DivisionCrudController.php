<?php

namespace App\Http\Controllers\Admin\Org\Division;

use App\Models\Admin\Division;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;

/** Foundation → Division: list / form screens over DivisionService (DEC-050). */
class DivisionCrudController extends CrudController
{
    use ListOperation {
        search as traitSearch;
        showDetailsRow as traitShowDetailsRow;
    }

    /** The division list data for the grid (Backpack search). */
    public function search()
    {
        $this->authorizeManage();

        return $this->traitSearch();
    }

    /** The expandable detail row of one division in the list (needs the manage permission). */
    public function showDetailsRow($id)
    {
        $this->authorizeManage();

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
        $this->authorizeManage();

        $this->crud->setListView('admin.org.division.list');
    }

    /** The division list screen. */
    public function index()
    {
        $this->authorizeManage();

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

            $mapped['department'] = $division->department?->name ?? '—';

            $imageUrl = $division->getFirstMediaUrl('division_image');
            $mapped['image'] = $imageUrl
                ? '<img src="'.$imageUrl.'" style="height:36px;width:36px;object-fit:cover;border-radius:6px;">'
                : '<span class="text-muted">—</span>';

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
                ],
                'data' => $gridData,
            ],
        ]);
    }

    private function authorizeManage(): void
    {
        if (! backpack_user()->can('org.entity.mg')) {
            abort(403, 'Unauthorized. You do not have permission to manage org entities.');
        }
    }
}
