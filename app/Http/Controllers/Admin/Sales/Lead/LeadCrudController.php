<?php

namespace App\Http\Controllers\Admin\Sales\Lead;

use App\Models\CRM\Lead;
use App\Models\CRM\LeadSource;
use App\Services\OrgService;
use App\Services\Sales\Lead\LeadService;
use App\Support\Ui\RowAction;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Http\Controllers\Operations\CreateOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\DeleteOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;
use Illuminate\Http\Request;

/**
 * Lead is a Sales-module resource (feeds into Enquiry conversion via the
 * "Process" action), so it is namespaced under Admin\Sales, matching the
 * menu_items.blade.php module grouping — same reasoning as LeadSource.
 *
 * No "lead.*" permission existed in xlr8_iam_permissions before this change.
 * Per the user's explicit direction (20-09-2026), minted 4 new permissions
 * (lead.view/create/edit/delete) following the app's real `resource.action`
 * convention, matching all pre-existing rows (module_code/process_code left
 * NULL).
 */
class LeadCrudController extends CrudController
{
    use CreateOperation;
    use DeleteOperation;
    use ListOperation {
        search as traitSearch;
        showDetailsRow as traitShowDetailsRow;
    }
    use UpdateOperation;

    /** Backpack set-up of the lead screens: model, route and entity names. */
    public function setup()
    {
        CRUD::setModel(Lead::class);
        CRUD::setRoute(config('backpack.base.route_prefix').'/sales/lead');
        CRUD::setEntityNameStrings('lead', 'leads');
    }

    /**
     * Overrides ListOperation's search()/showDetailsRow() to add a permission gate.
     * See the bug log (git history of docs/bugs) BUG-054: both trait defaults only check hasAccessOrFail('list'),
     * which is auto-allowed, so they bypassed every other check in this controller.
     */
    public function search()
    {
        if (! backpack_user()->can('sls.lead.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view leads.');
        }

        return $this->traitSearch();
    }

    /** The expandable detail row of one lead (needs `sls.lead.vw`). */
    public function showDetailsRow($id)
    {
        if (! backpack_user()->can('sls.lead.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view leads.');
        }

        return $this->traitShowDetailsRow($id);
    }

    protected function setupListOperation()
    {
        if (! backpack_user()->can('sls.lead.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view leads.');
        }

        $this->crud->setListView('admin.sales.lead.list');
    }

    /** The lead list screen (needs `sls.lead.vw`). */
    public function index()
    {
        if (! backpack_user()->can('sls.lead.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view leads.');
        }

        $this->crud->setListView('admin.sales.lead.list');

        $leads = Lead::with([
            'source',
            'segment',
            'model',
            'variant',
            'color',
        ])
            ->orderByDesc('id')->get();

        $gridData = $leads->map(function ($lead, $index) {
            $mapped = $lead->toArray();

            $mapped['status'] = ucfirst(str_replace('_', ' ', $lead->status));
            $mapped['serial_no'] = $index + 1;
            $mapped['customer_name'] = trim($lead->first_name.' '.$lead->last_name);
            $mapped['source_name'] = $lead->source->name ?? '—';
            $mapped['segment_name'] = $lead->segment->name ?? '—';
            $mapped['model_name'] = $lead->model->name ?? '—';
            $mapped['variant_name'] = $lead->variant->display_name
                ?? $lead->variant->custom_name
                ?? $lead->variant->oem_name
                ?? '—';
            $mapped['color_name'] = $lead->color->name ?? '—';

            $editUrl = backpack_url("sales/lead/{$lead->id}/edit");
            $processUrl = backpack_url('sales/enquiry/add-hot-enquiry?lead_no='.urlencode($lead->lead_no));

            // DEC-118 icon actions (UI audit 12-10): edit the lead, or process it into a hot enquiry
            $mapped['action'] = RowAction::group(
                RowAction::link('edit', $editUrl),
                RowAction::link('open', $processUrl, [], __('ui.tips.lead_process')),
            );

            return $mapped;
        })->values();

        return view('admin.sales.lead.list', [
            'title' => 'Lead Master',
            'gridConfig' => [
                'columns' => [
                    ['field' => 'serial_no',      'headerName' => 'S.No.'],
                    ['field' => 'lead_no',        'headerName' => 'Lead No.'],
                    ['field' => 'customer_name',  'headerName' => 'Customer'],
                    ['field' => 'mobile',         'headerName' => 'Contact No.'],
                    ['field' => 'source_name',    'headerName' => 'Lead Source'],
                    ['field' => 'segment_name',   'headerName' => 'Segment'],
                    ['field' => 'model_name',     'headerName' => 'Model'],
                    ['field' => 'variant_name',   'headerName' => 'Variant'],
                    ['field' => 'color_name',     'headerName' => 'Color'],
                    ['field' => 'priority',       'headerName' => 'Priority'],
                    ['field' => 'status',         'headerName' => 'Status'],
                    ['field' => 'action',         'headerName' => 'Actions'],
                ],
                'data' => $gridData,
            ],
        ]);
    }

    /** The new-lead form (needs `sls.lead.cr`). */
    public function create()
    {
        if (! backpack_user()->can('sls.lead.cr')) {
            abort(403, 'Unauthorized. You do not have permission to create leads.');
        }

        return view('admin.sales.lead.create', [
            'title' => 'Add New Lead',
            'sources' => LeadSource::where('is_active', 1)->orderBy('name')->pluck('name', 'code'),
            'segments' => OrgService::segments(),
            'models' => [],
            'colors' => [],
        ]);
    }

    /** Save a new lead from the form (needs `sls.lead.cr`). */
    public function store(Request $request)
    {
        if (! backpack_user()->can('sls.lead.cr')) {
            abort(403, 'Unauthorized. You do not have permission to create leads.');
        }

        // DEC-177: LeadService numbers the lead, stamps the capture date and reads the date in either format
        app(LeadService::class)->create($request->except(['lead_no', 'capture_date']));

        \Alert::success(__('sales.flash.lead_created_successfully'))->flash();

        return redirect(backpack_url('sales/lead'));
    }

    /** The edit form of one lead (needs `sls.lead.ed`). */
    public function edit($id)
    {
        if (! backpack_user()->can('sls.lead.ed')) {
            abort(403, 'Unauthorized. You do not have permission to edit leads.');
        }

        $lead = Lead::findOrFail($id);

        return view('admin.sales.lead.edit', [
            'title' => 'Edit Lead',
            'lead' => $lead,
            'sources' => LeadSource::where('is_active', 1)->orderBy('name')->pluck('name', 'code'),
            'segments' => OrgService::segments(),
            'models' => OrgService::models($lead->segment_code),
            // variants() returns code => [name, fuel_type, ...]; the view lists code => name.
            'variants' => array_map(fn (array $v) => $v['name'], OrgService::variants($lead->model_code)),
            'colors' => OrgService::colors($lead->variant_code),
        ]);
    }

    /** Save the changes to one lead (needs `sls.lead.ed`). */
    public function update(Request $request, $id)
    {
        if (! backpack_user()->can('sls.lead.ed')) {
            abort(403, 'Unauthorized. You do not have permission to edit leads.');
        }

        // DEC-177: through LeadService (status required once the lead exists; the number and capture date stay)
        app(LeadService::class)->update(Lead::findOrFail($id), ['status' => $request->input('status', '')] + $request->except(['lead_no', 'capture_date']));

        \Alert::success(__('sales.flash.lead_updated_successfully'))->flash();

        return redirect(backpack_url('sales/lead'));
    }

    /** Delete one lead (needs `sls.lead.dl`). */
    public function destroy($id)
    {
        if (! backpack_user()->can('sls.lead.dl')) {
            abort(403, 'Unauthorized. You do not have permission to delete leads.');
        }

        return $this->crud->delete($id);
    }

    /** AJAX: the variants of a model, for the lead form (needs `sls.lead.vw`). */
    public function getVariants($modelCode)
    {
        if (! backpack_user()->can('sls.lead.vw')) {
            abort(403, 'Unauthorized.');   // DEC-106: the look-up follows its screen's permission
        }

        return response()->json(OrgService::variants($modelCode));
    }

    /** AJAX: the colours of a variant, for the lead form (needs `sls.lead.vw`). */
    public function getColors($variantCode)
    {
        if (! backpack_user()->can('sls.lead.vw')) {
            abort(403, 'Unauthorized.');   // DEC-106: the look-up follows its screen's permission
        }

        return response()->json(OrgService::colors($variantCode));
    }

    /** AJAX: the models of a segment, for the lead form (needs `sls.lead.vw`). */
    public function getModels(string $segmentCode)
    {
        if (! backpack_user()->can('sls.lead.vw')) {
            abort(403, 'Unauthorized.');   // DEC-106: the look-up follows its screen's permission
        }

        return response()->json(OrgService::models($segmentCode));
    }
}
