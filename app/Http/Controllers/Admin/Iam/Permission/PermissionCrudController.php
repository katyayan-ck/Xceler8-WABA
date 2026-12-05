<?php

namespace App\Http\Controllers\Admin\Iam\Permission;

use App\Exports\Iam\PermissionCatalogueExport;
use App\Imports\Iam\PermissionCatalogueImport;
use App\Models\IAM\Permission;
use App\Services\IAM\PermissionCatalogueService;
use App\Services\IAM\Rbac\PermissionService;
use App\Services\IAM\RbacService;
use App\Support\Ui\RowAction;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Http\Controllers\Operations\CreateOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\DeleteOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Access control → Permissions: the `{module}.{process}.{activity}` catalogue with descriptions (DEC-104 / DEC-105).
 */
class PermissionCrudController extends CrudController
{
    use CreateOperation;
    use DeleteOperation;
    use ListOperation;
    use UpdateOperation;

    /** Backpack set-up of the permission screens: model, route and entity names. */
    public function setup()
    {
        CRUD::setModel(Permission::class);
        CRUD::setRoute(config('backpack.base.route_prefix').'/iam/permission');
        CRUD::setEntityNameStrings('permission', 'permissions');
    }

    protected function setupListOperation()
    {
        if (! backpack_user()->can('iam.rbac.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view permissions.');
        }

        $this->crud->setListView('admin.iam.permission.list');
    }

    /** The permission list screen (needs `iam.rbac.vw`). */
    public function index()
    {
        if (! backpack_user()->can('iam.rbac.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view permissions.');
        }

        $this->crud->setListView('admin.iam.permission.list');

        $permissions = Permission::with(['module', 'process'])->orderBy('name')->get();

        $gridData = $permissions->map(function ($permission, $index) {
            $mapped = $permission->toArray();
            $mapped['serial_no'] = $index + 1;
            $mapped['module_name'] = $permission->module->name ?? '—';
            $mapped['process_name'] = $permission->process->name ?? '—';

            $editUrl = backpack_url("iam/permission/{$permission->id}/edit");
            $mapped['action'] = RowAction::group(RowAction::link('edit', $editUrl));   // DEC-118

            return $mapped;
        })->values();

        return view('admin.iam.permission.list', [
            'title' => 'All Permissions',
            'gridConfig' => [
                'columns' => [
                    ['field' => 'serial_no', 'headerName' => 'S.No.'],
                    ['field' => 'module_name', 'headerName' => 'Module'],
                    ['field' => 'process_name', 'headerName' => 'Process'],
                    ['field' => 'name', 'headerName' => 'Permission Name', 'tooltipField' => 'description'],   // hover = what it does (DEC-104)
                    ['field' => 'description', 'headerName' => 'Description', 'tooltipField' => 'description', 'flex' => 1, 'minWidth' => 260],
                    ['field' => 'guard_name', 'headerName' => 'Guard'],
                    ['field' => 'action', 'headerName' => 'Actions'],
                ],
                'data' => $gridData,
            ],
        ]);
    }

    /** The new-permission form (needs `iam.rbac.mg`). */
    public function create(RbacService $rbacService)
    {
        if (! backpack_user()->can('iam.rbac.mg')) {
            abort(403, 'Unauthorized. You do not have permission to create permissions.');
        }

        $this->crud->setCreateView('admin.iam.permission.form');

        return view('admin.iam.permission.form', [
            'title' => 'Add Permission',
            'modules' => $rbacService->getActiveModules(),
            'processes' => [], // Empty array since none are selected yet
            'suffix' => '', // Empty for create mode
        ]);
    }

    /** The edit form of one permission (needs `iam.rbac.mg`). */
    public function edit($id, RbacService $rbacService)
    {
        if (! backpack_user()->can('iam.rbac.mg')) {
            abort(403, 'Unauthorized. You do not have permission to edit permissions.');
        }

        $this->crud->setEditView('admin.iam.permission.form');

        $permission = Permission::findOrFail($id);

        return view('admin.iam.permission.form', [
            'title' => 'Edit Permission',
            'permission' => $permission,
            'modules' => $rbacService->getActiveModules(),
            'processes' => $rbacService->getActiveProcessesByModule($permission->module_code),
            'suffix' => $rbacService->extractPermissionSuffix($permission->name),
        ]);
    }

    /** Save a new permission from the form (needs `iam.rbac.mg`). */
    public function store(Request $request)
    {
        if (! backpack_user()->can('iam.rbac.mg')) {
            abort(403, 'Unauthorized. You do not have permission to create permissions.');
        }

        app(PermissionService::class)->create($request->all());   // DEC-177 (web guard, DEC-104 name)

        \Alert::success(__('iam.flash.permission_created_successfully'))->flash();

        return redirect(backpack_url('iam/permission'));
    }

    /** Save the changes to one permission (needs `iam.rbac.mg`). */
    public function update(Request $request, $id)
    {
        if (! backpack_user()->can('iam.rbac.mg')) {
            abort(403, 'Unauthorized. You do not have permission to edit permissions.');
        }

        // DEC-177: PermissionService — the name is permanent (code checks it); module / process / description editable
        app(PermissionService::class)->update(Permission::findOrFail($id), $request->all());

        \Alert::success(__('iam.flash.permission_updated_successfully'))->flash();

        return redirect(backpack_url('iam/permission'));
    }

    /** Delete one permission (needs `iam.rbac.mg`). */
    public function destroy($id)
    {
        if (! backpack_user()->can('iam.rbac.mg')) {
            abort(403, 'Unauthorized. You do not have permission to delete permissions.');
        }

        return $this->crud->delete($id);
    }

    /** Download the permission catalogue (module → process → permission with descriptions, DEC-104). */
    public function exportCatalogue(PermissionCatalogueService $catalogue): BinaryFileResponse
    {
        if (! backpack_user()->can('iam.rbac.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view permissions.');
        }

        return Excel::download(new PermissionCatalogueExport($catalogue), 'Permission-catalogue-'.now()->format('Y-m-d').'.xlsx');
    }

    /** Upload an edited catalogue: writes the module / process / permission descriptions only (DEC-104). */
    public function importCatalogue(Request $request, PermissionCatalogueService $catalogue): RedirectResponse
    {
        if (! backpack_user()->can('iam.rbac.mg')) {
            abort(403, 'Unauthorized. You do not have permission to edit permissions.');
        }
        $request->validate(['file' => ['required', 'file', 'mimes:xlsx', 'max:5120']]);

        $import = new PermissionCatalogueImport($catalogue);
        Excel::import($import, $request->file('file'));

        \Alert::success(__('iam.flash.permission_catalogue_imported', $import->summary()))->flash();

        return redirect()->route('iam.permission.index');
    }

    /** AJAX: the processes of a module, for the permission form (needs `iam.rbac.mg`). */
    public function getProcesses($moduleCode, RbacService $rbacService)
    {
        if (! backpack_user()->can('iam.rbac.mg')) {
            abort(403, 'Unauthorized.');   // DEC-106: the look-up follows its screen's permission
        }

        // Reused logic through the service to power the AJAX endpoint
        return $rbacService->getActiveProcessesByModule($moduleCode);
    }
}
