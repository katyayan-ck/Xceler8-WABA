<?php

namespace App\Http\Controllers\Admin\Sales\TestDrive;

use App\Models\CRM\TestDrive;
use App\Services\Sales\TestDrive\TestDriveService;
use App\Support\Ui\RowAction;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Sales → Test Drive: list, schedule and update test drives (restored from the Sales team build, DEC-131). Writes go
 * through TestDriveService (DEC-050). Test drives belong to the enquiry flow, so they use the enquiry permissions:
 * `sls.enqr.vw` to view, `sls.enqr.cr` to schedule, `sls.enqr.ed` to update.
 */
class TestDriveCrudController extends CrudController
{
    use ListOperation {
        search as traitSearch;
        showDetailsRow as traitShowDetailsRow;
    }

    /** Inject the write service. */
    public function __construct(private TestDriveService $testDrives)
    {
        parent::__construct();
    }

    /** Backpack set-up: model, route and entity names. */
    public function setup()
    {
        CRUD::setModel(TestDrive::class);
        CRUD::setRoute(config('backpack.base.route_prefix').'/sales/test-drive');
        CRUD::setEntityNameStrings('test drive', 'test drives');
    }

    /** The test drive list data for the grid (Backpack search) (needs `sls.enqr.vw`). */
    public function search()
    {
        $this->authorize('sls.enqr.vw');

        return $this->traitSearch();
    }

    /** The expandable detail row of one test drive (needs `sls.enqr.vw`). */
    public function showDetailsRow($id)
    {
        $this->authorize('sls.enqr.vw');

        return $this->traitShowDetailsRow($id);
    }

    /** The test drive list (needs `sls.enqr.vw`). */
    public function index(): View
    {
        $this->authorize('sls.enqr.vw');

        $canEdit = backpack_user()->can('sls.enqr.ed');
        $rows = TestDrive::query()->orderByDesc('id')->get()->values()->map(fn (TestDrive $td, int $i) => [
            'serial_no' => $i + 1,
            'test_drive_no' => $td->test_drive_no ?? '—',
            'enquiry_no' => $td->enquiry_no ?? '—',
            'customer_name' => $td->customer_name ?? '—',
            'customer_phone' => $td->customer_phone ?? '—',
            'model' => $td->model ?? '—',
            'variant' => $td->variant ?? '—',
            'stage' => $td->stage ?? '—',
            'sc_code' => $td->sc_code ?? '—',
            'scheduled_td_start_time' => $td->scheduled_td_start_time ? site_datetime($td->scheduled_td_start_time) : '—',
            'actual_td_start_time' => $td->actual_td_start_time ? site_datetime($td->actual_td_start_time) : '—',
            'action' => $canEdit ? RowAction::group(RowAction::link('edit', route('sales.test-drive.edit', $td->id))) : '',
        ]);

        return view('admin.sales.test-drive.list', [
            'title' => 'Test Drives',
            'rows' => $rows,
            'canCreate' => backpack_user()->can('sls.enqr.cr'),
        ]);
    }

    /** The schedule-a-test-drive form (needs `sls.enqr.cr`). */
    public function create(): View
    {
        $this->authorize('sls.enqr.cr');

        return view('admin.sales.test-drive.form', ['title' => 'Schedule Test Drive', 'stages' => TestDriveService::STAGES]);
    }

    /** The update form of one test drive (needs `sls.enqr.ed`). */
    public function edit($id): View
    {
        $this->authorize('sls.enqr.ed');

        return view('admin.sales.test-drive.form', [
            'title' => 'Update Test Drive',
            'entry' => TestDrive::findOrFail($id),
            'stages' => TestDriveService::STAGES,
        ]);
    }

    /** Schedule a test drive through TestDriveService (needs `sls.enqr.cr`). */
    public function store(Request $request): RedirectResponse
    {
        $this->authorize('sls.enqr.cr');

        $this->testDrives->create($request->except(['_token', '_method']));
        \Alert::success(__('sales.flash.test_drive_scheduled'))->flash();

        return redirect()->route('sales.test-drive.index');
    }

    /** Update a test drive through TestDriveService (needs `sls.enqr.ed`). */
    public function update(Request $request, $id): RedirectResponse
    {
        $this->authorize('sls.enqr.ed');

        $this->testDrives->update(TestDrive::findOrFail($id), $request->except(['_token', '_method']));
        \Alert::success(__('sales.flash.test_drive_updated'))->flash();

        return redirect()->route('sales.test-drive.index');
    }

    /** Stop with 403 unless the signed-in user holds $permission. */
    private function authorize(string $permission): void
    {
        if (! backpack_user()->can($permission)) {
            abort(403, 'Unauthorized. You do not have permission to perform this action.');
        }
    }
}
