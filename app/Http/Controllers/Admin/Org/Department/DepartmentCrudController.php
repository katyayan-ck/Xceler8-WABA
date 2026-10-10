<?php

namespace App\Http\Controllers\Admin\Org\Department;

use App\Models\Admin\Department;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;

/** Foundation → Department: list / form screens over DepartmentService (DEC-050). */
class DepartmentCrudController extends CrudController
{
    use ListOperation {
        search as traitSearch;
        showDetailsRow as traitShowDetailsRow;
    }

    /** The department list data for the grid (Backpack search). */
    public function search()
    {
        $this->authorizeManage();

        return $this->traitSearch();
    }

    /** The expandable detail row of one department in the list (needs the manage permission). */
    public function showDetailsRow($id)
    {
        $this->authorizeManage();

        return $this->traitShowDetailsRow($id);
    }

    /** Backpack set-up of the department screens: model, route and entity names. */
    public function setup()
    {
        CRUD::setModel(Department::class);
        CRUD::setRoute(config('backpack.base.route_prefix').'/org/department');
        CRUD::setEntityNameStrings('department', 'xlr8_admin_department');
    }

    protected function setupListOperation()
    {
        $this->authorizeManage();

        $this->crud->setListView('admin.org.department.list');
    }

    /** The department list screen. */
    public function index()
    {
        $this->authorizeManage();

        $this->crud->setListView('admin.org.department.list');

        $xlr8_admin_department = Department::select([
            'id',
            'code',
            'name',
            'description',
            'is_active',
        ])
            ->orderBy('id', 'desc')
            ->get();

        $gridData = $xlr8_admin_department->map(function ($dept, $index) {
            $mapped = $dept->toArray();
            $mapped['serial_no'] = $index + 1;
            $mapped['is_active'] = $dept->is_active ? 'Active' : 'Inactive';

            $imageUrl = $dept->getFirstMediaUrl('department_image');
            $mapped['image'] = $imageUrl
                ? '<img src="'.$imageUrl.'" style="height:36px;width:36px;object-fit:cover;border-radius:6px;">'
                : '<span class="text-muted">—</span>';

            return $mapped;
        })->values();

        return view('admin.org.department.list', [
            'title' => 'All Departments',
            'gridConfig' => [
                'columns' => [
                    ['field' => 'serial_no',    'headerName' => 'S.No.'],
                    ['field' => 'image',        'headerName' => 'Image'],
                    ['field' => 'code',         'headerName' => 'Code'],
                    ['field' => 'name',         'headerName' => 'Department Name'],
                    ['field' => 'description',  'headerName' => 'Description'],
                    ['field' => 'is_active',    'headerName' => 'Is Active'],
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
