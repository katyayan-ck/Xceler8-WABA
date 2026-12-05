<?php

namespace App\Http\Controllers\Admin\Iam\Process;

use App\Models\IAM\Process;
use App\Services\IAM\Rbac\ProcessService;
use App\Services\IAM\RbacService;
use App\Support\Ui\RowAction;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Http\Controllers\Operations\CreateOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\DeleteOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;
use Illuminate\Http\Request;

/** Access control → Processes: the processes of each module (DEC-104). */
class ProcessCrudController extends CrudController
{
    use CreateOperation;
    use DeleteOperation;
    use ListOperation;
    use UpdateOperation;

    /** Backpack set-up of the process screens: model, route and entity names. */
    public function setup()
    {
        CRUD::setModel(Process::class);
        CRUD::setRoute(config('backpack.base.route_prefix').'/iam/process');
        CRUD::setEntityNameStrings('process', 'processes');
    }

    protected function setupListOperation()
    {
        if (! backpack_user()->can('iam.rbac.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view processes.');
        }

        $this->crud->setListView('admin.iam.process.list');
    }

    /** The process list screen (needs `iam.rbac.vw`). */
    public function index()
    {
        if (! backpack_user()->can('iam.rbac.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view processes.');
        }

        $this->crud->setListView('admin.iam.process.list');

        $processes = Process::with('module')->orderBy('id', 'desc')->get();

        $gridData = $processes->map(function ($process, $index) {
            $mapped = $process->toArray();
            $mapped['serial_no'] = $index + 1;
            $mapped['module_name'] = $process->module->name ?? '—';
            $mapped['is_active'] = $process->is_active ? 'Active' : 'Inactive';
            $editUrl = backpack_url("iam/process/{$process->id}/edit");
            $mapped['action'] = RowAction::group(RowAction::link('edit', $editUrl));   // DEC-118

            return $mapped;
        })->values();

        return view('admin.iam.process.list', [
            'title' => 'All Processes',
            'gridConfig' => [
                'columns' => [
                    ['field' => 'serial_no', 'headerName' => 'S.No.'],
                    ['field' => 'module_name', 'headerName' => 'Module'],
                    ['field' => 'code', 'headerName' => 'Code'],
                    ['field' => 'name', 'headerName' => 'Process Name'],
                    ['field' => 'description', 'headerName' => 'Description'],
                    ['field' => 'is_active', 'headerName' => 'Active'],
                    ['field' => 'action', 'headerName' => 'Actions'],
                ],
                'data' => $gridData,
            ],
        ]);
    }

    /** The new-process form (needs `iam.rbac.mg`). */
    public function create(RbacService $rbacService)
    {
        if (! backpack_user()->can('iam.rbac.mg')) {
            abort(403, 'Unauthorized. You do not have permission to create processes.');
        }

        $this->crud->setCreateView('admin.iam.process.form');

        return view('admin.iam.process.form', [
            'title' => 'Add New Process',
            'modules' => $rbacService->getActiveModules(),
            'activePermissions' => [], // Empty array for create mode
        ]);
    }

    /** The edit form of one process (needs `iam.rbac.mg`). */
    public function edit($id, RbacService $rbacService)
    {
        if (! backpack_user()->can('iam.rbac.mg')) {
            abort(403, 'Unauthorized. You do not have permission to edit processes.');
        }

        $this->crud->setEditView('admin.iam.process.form');

        $process = Process::findOrFail($id);

        return view('admin.iam.process.form', [
            'title' => 'Edit Process - '.$process->name,
            'process' => $process,
            'modules' => $rbacService->getActiveModules(),
            'activePermissions' => $rbacService->getPermissionNamesByProcess($process->code),
        ]);
    }

    /** Save a new process from the form (needs `iam.rbac.mg`). */
    public function store(Request $request)
    {
        if (! backpack_user()->can('iam.rbac.mg')) {
            abort(403, 'Unauthorized. You do not have permission to create processes.');
        }

        app(ProcessService::class)->create(['is_active' => $request->boolean('is_active')] + $request->all());   // DEC-177

        \Alert::success(__('iam.flash.process_created_successfully'))->flash();

        return redirect(backpack_url('iam/process'));
    }

    /** Save the changes to one process (needs `iam.rbac.mg`). */
    public function update(Request $request, $id)
    {
        if (! backpack_user()->can('iam.rbac.mg')) {
            abort(403, 'Unauthorized. You do not have permission to edit processes.');
        }

        // DEC-177: ProcessService — the code is permanent; a process with permissions is not deactivated (field error)
        app(ProcessService::class)->update(Process::findOrFail($id), ['is_active' => $request->boolean('is_active')] + $request->all());

        \Alert::success(__('iam.flash.process_updated_successfully'))->flash();

        return redirect(backpack_url('iam/process'));
    }

    /** Delete one process (needs `iam.rbac.mg`). */
    public function destroy($id)
    {
        if (! backpack_user()->can('iam.rbac.mg')) {
            abort(403, 'Unauthorized. You do not have permission to delete processes.');
        }

        return $this->crud->delete($id);
    }
}
