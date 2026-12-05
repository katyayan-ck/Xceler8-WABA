<?php

namespace App\Http\Controllers\Admin\Sales\LeadSource;

use App\Models\CRM\LeadSource;
use App\Services\Sales\Lead\LeadSourceService;
use App\Support\Ui\RowAction;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Http\Controllers\Operations\CreateOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\DeleteOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;
use Illuminate\Http\Request;

/**
 * Lead Source is a Sales-module configuration entity (feeds the "Source"
 * dropdown on Enquiry/Campaign), so it is namespaced under Admin\Sales,
 * matching the menu_items.blade.php module grouping — not Admin\Crm.
 *
 * No "lead_source.*" permission existed in xlr8_iam_permissions before this
 * change — this domain had zero permission coverage at all. Per the user's
 * explicit direction (20-09-2026), minted 4 new permissions
 * (lead_source.view/create/edit/delete) following the app's real
 * `resource.action` convention, matching the existing 76 rows exactly
 * (module_code/process_code left NULL, same as every other real permission —
 * confirmed those columns are nullable and unpopulated on 100% of existing rows).
 */
class LeadSourceCrudController extends CrudController
{
    use CreateOperation;
    use DeleteOperation;
    use ListOperation {
        search as traitSearch;
        showDetailsRow as traitShowDetailsRow;
    }
    use UpdateOperation;

    /** Backpack set-up of the lead source screens: model, route and entity names. */
    public function setup()
    {
        CRUD::setModel(LeadSource::class);
        CRUD::setRoute(config('backpack.base.route_prefix').'/sales/lead-source');
        CRUD::setEntityNameStrings('lead source', 'lead sources');
    }

    /**
     * Overrides ListOperation's search()/showDetailsRow() to add a permission gate.
     * See the bug log (git history of docs/bugs) BUG-054: both trait defaults only check hasAccessOrFail('list'),
     * which is auto-allowed, so they bypassed every other check in this controller.
     */
    public function search()
    {
        if (! backpack_user()->can('sls.ldsr.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view lead sources.');
        }

        return $this->traitSearch();
    }

    /** The expandable detail row of one lead source (needs `sls.ldsr.vw`). */
    public function showDetailsRow($id)
    {
        if (! backpack_user()->can('sls.ldsr.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view lead sources.');
        }

        return $this->traitShowDetailsRow($id);
    }

    protected function setupListOperation()
    {
        if (! backpack_user()->can('sls.ldsr.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view lead sources.');
        }

        $this->crud->setListView('admin.sales.lead-source.list');
    }

    /** The lead source list screen (needs `sls.ldsr.vw`). */
    public function index()
    {
        if (! backpack_user()->can('sls.ldsr.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view lead sources.');
        }

        $this->crud->setListView('admin.sales.lead-source.list');

        $leadSources = LeadSource::select([
            'id',
            'code',
            'name',
            'description',
            'is_active',
        ])
            ->orderBy('created_at', 'desc')->get();

        $gridData = $leadSources->map(function ($source, $index) {
            $mapped = $source->toArray();
            $mapped['serial_no'] = $index + 1;
            $mapped['is_active'] = $source->is_active ? 'Active' : 'Inactive';

            $editUrl = backpack_url("sales/lead-source/{$source->id}/edit");

            $mapped['action'] = RowAction::group(RowAction::link('edit', $editUrl));   // DEC-118 icon action (UI audit 12-10)

            return $mapped;
        })->values();

        return view('admin.sales.lead-source.list', [
            'title' => 'All Lead Sources',
            'gridConfig' => [
                'columns' => [
                    ['field' => 'serial_no',    'headerName' => 'S.No.'],
                    ['field' => 'code',         'headerName' => 'Code'],
                    ['field' => 'name',         'headerName' => 'Source Name'],
                    ['field' => 'description',  'headerName' => 'Description'],
                    ['field' => 'is_active',    'headerName' => 'Is Active'],
                    ['field' => 'action',       'headerName' => 'Actions'],
                ],
                'data' => $gridData,
            ],
        ]);
    }

    /** The new-lead source form (needs `sls.ldsr.cr`). */
    public function create()
    {
        if (! backpack_user()->can('sls.ldsr.cr')) {
            abort(403, 'Unauthorized. You do not have permission to create lead sources.');
        }

        $this->crud->setCreateView('admin.sales.lead-source.create');

        return view('admin.sales.lead-source.create', [
            'title' => 'Add New Lead Source',
        ]);
    }

    /** AJAX: whether a lead-source code is already taken (needs `sls.ldsr.vw`). */
    public function checkCode(Request $request)
    {
        if (! backpack_user()->can('sls.ldsr.vw')) {
            abort(403, 'Unauthorized.');   // DEC-106: the look-up follows its screen's permission
        }

        $exists = LeadSource::where('code', strtoupper(trim($request->code)))
            ->exists();

        return response()->json([
            'exists' => $exists,
        ]);
    }

    /** Save a new lead source from the form (needs `sls.ldsr.cr`). */
    public function store(Request $request)
    {
        if (! backpack_user()->can('sls.ldsr.cr')) {
            abort(403, 'Unauthorized. You do not have permission to create lead sources.');
        }

        app(LeadSourceService::class)->create($request->all());   // DEC-177: the only write path (clears the cache)

        \Alert::success(__('sales.flash.lead_source_created_successfully'))->flash();

        return redirect(backpack_url('sales/lead-source'));
    }

    /** The edit form of one lead source (needs `sls.ldsr.ed`). */
    public function edit($id)
    {
        if (! backpack_user()->can('sls.ldsr.ed')) {
            abort(403, 'Unauthorized. You do not have permission to edit lead sources.');
        }

        $this->crud->setEditView('admin.sales.lead-source.edit');

        $leadSource = LeadSource::findOrFail($id);

        return view('admin.sales.lead-source.edit', [
            'title' => 'Edit Lead Source - '.$leadSource->name,
            'leadSource' => $leadSource,
        ]);
    }

    /** Save the changes to one lead source (needs `sls.ldsr.ed`). */
    public function update(Request $request, $id)
    {
        if (! backpack_user()->can('sls.ldsr.ed')) {
            abort(403, 'Unauthorized. You do not have permission to edit lead sources.');
        }

        app(LeadSourceService::class)->update(LeadSource::findOrFail($id), $request->all());   // DEC-177

        \Alert::success(__('sales.flash.lead_source_updated_successfully'))->flash();

        return redirect(backpack_url('sales/lead-source'));
    }

    /** Delete one lead source (needs `sls.ldsr.dl`). */
    public function destroy($id)
    {
        if (! backpack_user()->can('sls.ldsr.dl')) {
            abort(403, 'Unauthorized. You do not have permission to delete lead sources.');
        }

        return $this->crud->delete($id);
    }
}
