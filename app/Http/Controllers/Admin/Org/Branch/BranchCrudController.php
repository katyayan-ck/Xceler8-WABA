<?php

namespace App\Http\Controllers\Admin\Org\Branch;

use App\Models\Admin\Branch;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;

/** Foundation → Branch: list / form screens over BranchService (DEC-050); gated by `org.entity.mg`. */
class BranchCrudController extends CrudController
{
    use ListOperation {
        search as traitSearch;
        showDetailsRow as traitShowDetailsRow;
    }

    /** The branch list data for the grid (Backpack search). */
    public function search()
    {
        $this->authorizeManage();

        return $this->traitSearch();
    }

    /** The expandable detail row of one branch in the list (needs the manage permission). */
    public function showDetailsRow($id)
    {
        $this->authorizeManage();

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
        $this->authorizeManage();

        $this->crud->setListView('admin.org.branch.list');
    }

    /** The branch list screen. */
    public function index()
    {
        $this->authorizeManage();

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
