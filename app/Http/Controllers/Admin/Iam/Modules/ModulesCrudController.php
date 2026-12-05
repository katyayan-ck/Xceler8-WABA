<?php

namespace App\Http\Controllers\Admin\Iam\Modules;

use App\Models\IAM\Module;
use App\Services\IAM\Rbac\ModuleService;
use App\Services\IAM\RbacService;
use App\Support\Ui\RowAction;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Http\Controllers\Operations\CreateOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\DeleteOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;
use Illuminate\Http\Request;

/** Access control → Modules: the module catalogue of the permission codes (DEC-104). */
class ModulesCrudController extends CrudController
{
    use CreateOperation;
    use DeleteOperation;
    use ListOperation;
    use UpdateOperation;

    /** Backpack set-up of the module screens: model, route and entity names. */
    public function setup()
    {
        CRUD::setModel(Module::class);
        CRUD::setRoute(config('backpack.base.route_prefix').'/iam/module');
        CRUD::setEntityNameStrings('module', 'modules');
    }

    protected function setupListOperation()
    {
        if (! backpack_user()->can('iam.rbac.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view modules.');
        }

        $this->crud->setListView('admin.iam.modules.list');
    }

    /** The module list screen (needs `iam.rbac.vw`). */
    public function index()
    {
        if (! backpack_user()->can('iam.rbac.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view modules.');
        }

        $this->crud->setListView('admin.iam.modules.list');

        $modules = Module::orderBy('id', 'desc')->get();

        $gridData = $modules->map(function ($module, $index) {
            $mapped = $module->toArray();
            $mapped['serial_no'] = $index + 1;
            $mapped['is_active'] = $module->is_active ? 'Active' : 'Inactive';
            $editUrl = backpack_url("iam/module/{$module->id}/edit");
            $mapped['action'] = RowAction::group(RowAction::link('edit', $editUrl));   // DEC-118

            return $mapped;
        })->values();

        return view('admin.iam.modules.list', [
            'title' => 'All Modules',
            'gridConfig' => [
                'columns' => [
                    ['field' => 'serial_no', 'headerName' => 'S.No.'],
                    ['field' => 'code', 'headerName' => 'Code'],
                    ['field' => 'name', 'headerName' => 'Module Name'],
                    ['field' => 'description', 'headerName' => 'Description'],
                    ['field' => 'is_active', 'headerName' => 'Active'],
                    ['field' => 'action', 'headerName' => 'Actions'],
                ],
                'data' => $gridData,
            ],
        ]);
    }

    /** The new-module form (needs `iam.rbac.mg`). */
    public function create()
    {
        if (! backpack_user()->can('iam.rbac.mg')) {
            abort(403, 'Unauthorized. You do not have permission to create modules.');
        }

        $this->crud->setCreateView('admin.iam.modules.form');

        return view('admin.iam.modules.form', [
            'title' => 'Add New Module',
            'activeProcesses' => [], // Empty array for create mode
        ]);
    }

    /** The edit form of one module (needs `iam.rbac.mg`). */
    public function edit($id, RbacService $rbacService)
    {
        if (! backpack_user()->can('iam.rbac.mg')) {
            abort(403, 'Unauthorized. You do not have permission to edit modules.');
        }

        $this->crud->setEditView('admin.iam.modules.form');

        $module = Module::findOrFail($id);

        return view('admin.iam.modules.form', [
            'title' => 'Edit Module - '.$module->name,
            'module' => $module,
            'activeProcesses' => $rbacService->getActiveProcessNamesByModule($module->code),
        ]);
    }

    /** Save a new module from the form (needs `iam.rbac.mg`). */
    public function store(Request $request)
    {
        if (! backpack_user()->can('iam.rbac.mg')) {
            abort(403, 'Unauthorized. You do not have permission to create modules.');
        }

        app(ModuleService::class)->create(['is_active' => $request->boolean('is_active')] + $request->all());   // DEC-177

        \Alert::success(__('iam.flash.module_created_successfully'))->flash();

        return redirect(backpack_url('iam/module'));
    }

    /** Save the changes to one module (needs `iam.rbac.mg`). */
    public function update(Request $request, $id)
    {
        if (! backpack_user()->can('iam.rbac.mg')) {
            abort(403, 'Unauthorized. You do not have permission to edit modules.');
        }

        // DEC-177: ModuleService — the code is permanent; a module with active processes is not deactivated (field error)
        app(ModuleService::class)->update(Module::findOrFail($id), ['is_active' => $request->boolean('is_active')] + $request->all());

        \Alert::success(__('iam.flash.module_updated_successfully'))->flash();

        return redirect(backpack_url('iam/module'));
    }

    /** Delete one module (needs `iam.rbac.mg`). */
    public function destroy($id)
    {
        if (! backpack_user()->can('iam.rbac.mg')) {
            abort(403, 'Unauthorized. You do not have permission to delete modules.');
        }

        return $this->crud->delete($id);
    }
}
