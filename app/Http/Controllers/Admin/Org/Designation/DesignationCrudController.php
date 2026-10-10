<?php

namespace App\Http\Controllers\Admin\Org\Designation;

use App\Models\Admin\Designation;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;

/**
 * Foundation → Designation, lite edition (owner 10-10, to-do 1.23): a read-only paginated list. No create / edit /
 * permission screens; designations and their permissions (designations are the roles, DEC-018) are managed in the main
 * application (dev/admin). Gated by `org.entity.mg`.
 */
class DesignationCrudController extends CrudController
{
    use ListOperation {
        search as traitSearch;
        showDetailsRow as traitShowDetailsRow;
    }

    /** The designation list data for the grid (Backpack search). */
    public function search()
    {
        $this->authorizeManage();

        return $this->traitSearch();
    }

    /** The expandable detail row of one designation in the list (needs the manage permission). */
    public function showDetailsRow($id)
    {
        $this->authorizeManage();

        return $this->traitShowDetailsRow($id);
    }

    /** Backpack set-up of the designation list: model, route and entity names. */
    public function setup()
    {
        CRUD::setModel(Designation::class);
        CRUD::setRoute(config('backpack.base.route_prefix').'/org/designation');
        CRUD::setEntityNameStrings('designation', 'designations');
    }

    protected function setupListOperation()
    {
        $this->authorizeManage();

        $this->crud->setListView('admin.org.designation.list');
    }

    /** The designation list screen. */
    public function index()
    {
        $this->authorizeManage();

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
            $mapped['reports_to'] = $desig->parentDesignation?->name ?? '-';

            $imageUrl = $desig->getFirstMediaUrl('designation_image');
            $mapped['image'] = $imageUrl
                ? '<img src="'.$imageUrl.'" style="height:36px;width:36px;object-fit:cover;border-radius:6px;">'
                : '<span class="text-muted">—</span>';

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
