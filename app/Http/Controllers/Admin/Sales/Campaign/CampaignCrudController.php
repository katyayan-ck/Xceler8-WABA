<?php

namespace App\Http\Controllers\Admin\Sales\Campaign;

use App\Models\CRM\Campaign;
use App\Services\OrgService;
use App\Services\Sales\Campaign\CampaignService;
use App\Support\Ui\RowAction;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Illuminate\Http\Request;

/**
 * Campaign is a Sales-module resource (marketing activities tied to
 * Enquiries), namespaced under Admin\Sales per the menu_items.blade.php
 * module grouping, same reasoning as LeadSource/Lead.
 *
 * NOTE: like VehicleModelCrudController, this uses no Backpack Operation
 * traits at all and is wired via fully manual routes in
 * routes/backpack/sales/campaign.php (not Route::crud() — that call is a pre-existing
 * no-op left in place, since it never registered any routes without a trait).
 * Preserved that shape exactly.
 *
 * No "campaign.*" permission existed in xlr8_iam_permissions before this
 * change. Per the user's standing direction, minted 4 new permissions
 * (campaign.view/create/edit/delete) following the app's `resource.action`
 * convention, matching all pre-existing rows (module_code/process_code left
 * NULL).
 */
class CampaignCrudController extends CrudController
{
    /** Backpack set-up of the campaign screens: model, route and entity names. */
    public function setup()
    {
        $this->crud->setModel(Campaign::class);
        $this->crud->setRoute(backpack_url('sales/campaign'));
        $this->crud->setEntityNameStrings('Campaign', 'Campaigns');
    }

    /** The campaign list screen (needs `sls.cmpn.vw`). */
    public function index()
    {
        if (! backpack_user()->can('sls.cmpn.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view campaigns.');
        }

        $this->crud->setListView('admin.sales.campaign.list');

        $campaigns = Campaign::with(['segment', 'model'])
            ->select([
                'id',
                'name',
                'segment_code',
                'model_code',
                'activity_code',
                'start_date',
                'end_date',
                'branch_code',
                'location_code',
            ])
            ->latest()->get();

        $gridData = $campaigns->map(function ($campaign, $index) {
            $mapped = $campaign->toArray();

            $mapped['serial_no'] = $index + 1;
            $mapped['segment_name'] = $campaign->segment->name ?? '—';
            $mapped['model_name'] = $campaign->model->name ?? '—';
            $mapped['activity_name'] = OrgService::getKeyValueByCode($campaign->activity_code)->value ?? '—';
            $mapped['branch_name'] = OrgService::branchName($campaign->branch_code);
            $mapped['location_name'] = OrgService::locationName($campaign->location_code);
            $mapped['start_date'] = site_date($campaign->start_date, '-');
            $mapped['end_date'] = site_date($campaign->end_date, '-');

            $editUrl = backpack_url("sales/campaign/{$campaign->id}/edit");

            $mapped['action'] = RowAction::group(RowAction::link('edit', $editUrl));   // DEC-118 icon action (UI audit 12-10)

            return $mapped;
        })->values();

        return view('admin.sales.campaign.list', [
            'title' => 'Campaign List',
            'gridConfig' => [
                'columns' => [
                    ['field' => 'serial_no',     'headerName' => 'S.No.'],
                    ['field' => 'name',          'headerName' => 'Activity Name'],
                    ['field' => 'segment_name',  'headerName' => 'Segment'],
                    ['field' => 'model_name',    'headerName' => 'Model'],
                    ['field' => 'activity_name', 'headerName' => 'Activity Type'],
                    ['field' => 'start_date',    'headerName' => 'Start Date'],
                    ['field' => 'end_date',      'headerName' => 'End Date'],
                    ['field' => 'action',        'headerName' => 'Action'],
                ],
                'data' => $gridData,
            ],
        ]);
    }

    /** The new-campaign form (needs `sls.cmpn.cr`). */
    public function create()
    {
        if (! backpack_user()->can('sls.cmpn.cr')) {
            abort(403, 'Unauthorized. You do not have permission to create campaigns.');
        }

        $this->crud->setCreateView('admin.sales.campaign.create');

        return view('admin.sales.campaign.create', [
            'title' => 'Add Campaign',
            'segments' => OrgService::segments(),
            'models' => [],
            'branches' => OrgService::branches(),
            'locations' => [],
            'activity_types' => OrgService::keywordValueByCode('ACTIVITY_TYPE'),
        ]);
    }

    /** Save a new campaign from the form (needs `sls.cmpn.cr`). */
    public function store(Request $request)
    {
        if (! backpack_user()->can('sls.cmpn.cr')) {
            abort(403, 'Unauthorized. You do not have permission to create campaigns.');
        }

        app(CampaignService::class)->create($request->all());   // DEC-177: the campaign's write path (rules + formats)

        \Alert::success(__('sales.flash.campaign_created_successfully'))->flash();

        return redirect()->route('sales.campaign.index');
    }

    /** The edit form of one campaign (needs `sls.cmpn.ed`). */
    public function edit($id)
    {
        if (! backpack_user()->can('sls.cmpn.ed')) {
            abort(403, 'Unauthorized. You do not have permission to edit campaigns.');
        }

        $this->crud->setEditView('admin.sales.campaign.create');

        $campaign = Campaign::findOrFail($id);

        return view('admin.sales.campaign.create', [
            'title' => 'Edit Campaign',
            'campaign' => $campaign,
            'segments' => OrgService::segments(),
            'models' => OrgService::models($campaign->segment_code),
            'branches' => OrgService::branches(),
            'locations' => OrgService::locations($campaign->branch_code),
            'activity_types' => OrgService::keywordValueByCode('ACTIVITY_TYPE'),
        ]);
    }

    /** Save the changes to one campaign (needs `sls.cmpn.ed`). */
    public function update(Request $request, $id)
    {
        if (! backpack_user()->can('sls.cmpn.ed')) {
            abort(403, 'Unauthorized. You do not have permission to edit campaigns.');
        }

        app(CampaignService::class)->update(Campaign::findOrFail($id), $request->all() + ['forever' => 0]);   // DEC-177

        \Alert::success(__('sales.flash.campaign_updated_successfully'))->flash();

        return redirect()->route('sales.campaign.index');
    }

    /** Delete one campaign (needs `sls.cmpn.dl`). */
    public function destroy($id)
    {
        if (! backpack_user()->can('sls.cmpn.dl')) {
            abort(403, 'Unauthorized. You do not have permission to delete campaigns.');
        }

        app(CampaignService::class)->delete(Campaign::findOrFail($id));   // DEC-177 (the actor is stamped on delete)

        return response()->json([
            'success' => true,
            'message' => __('sales.flash.campaign_deleted'),
        ]);
    }

    /** AJAX: the vehicle models of a segment, for the campaign form (needs `sls.cmpn.vw`). */
    public function getModels($segmentCode)
    {
        if (! backpack_user()->can('sls.cmpn.vw')) {
            abort(403, 'Unauthorized.');   // DEC-106: the look-up follows its screen's permission
        }

        return response()->json(OrgService::models($segmentCode));
    }

    /** AJAX: the locations of a branch, for the campaign form (needs `sls.cmpn.vw`). */
    public function getLocations($branchCode)
    {
        if (! backpack_user()->can('sls.cmpn.vw')) {
            abort(403, 'Unauthorized.');   // DEC-106: the look-up follows its screen's permission
        }

        return response()->json(OrgService::locations($branchCode));
    }
}
