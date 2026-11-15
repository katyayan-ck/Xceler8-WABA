<?php

namespace App\Http\Controllers\Admin\Vehicle\Segment;

use App\Models\Vehicle\Segment;
use App\Services\Vehicle\SegmentService;
use App\Support\Ui\RowAction;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;
use Illuminate\Http\Request;

/** Vehicle → Segments: list / form screens over SegmentService (DEC-050). */
class SegmentCrudController extends CrudController
{
    use ListOperation;

    /** Backpack set-up of the segment screens: model, route and entity names. */
    public function setup()
    {
        CRUD::setModel(Segment::class);
        CRUD::setRoute(config('backpack.base.route_prefix').'/vehicle/segment');
        CRUD::setEntityNameStrings('segment', 'segments');
    }

    protected function setupListOperation()
    {
        if (! backpack_user()->can('veh.seg.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view segments.');
        }

        $this->crud->setListView('admin.vehicle.segment.list');
    }

    /** The segment list screen (needs `veh.seg.vw`). */
    public function index()
    {
        if (! backpack_user()->can('veh.seg.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view segments.');
        }

        $this->crud->setListView('admin.vehicle.segment.list');

        $segments = Segment::orderBy('id', 'desc')->get();

        $canEdit = backpack_user()->can('veh.seg.ed');
        $gridData = $segments->map(function ($segment, $index) use ($canEdit) {
            $mapped = $segment->toArray();
            $mapped['serial_no'] = $index + 1;

            $mapped['is_active'] = $segment->is_active ? 'Active' : 'Inactive';
            // owner 16-11: the WhatsApp number IDs are edited here; the rest of the segment stays read-only
            $mapped['action'] = $canEdit
                ? RowAction::group(RowAction::link('edit', backpack_url("vehicle/segment/{$segment->id}/edit"), [], 'Edit — the WhatsApp number IDs of this segment'))
                : '';

            return $mapped;
        })->values();

        return view('admin.vehicle.segment.list', [
            'title' => 'All Segments',
            'gridConfig' => [
                'columns' => [
                    ['field' => 'serial_no', 'headerName' => 'S.No.'],
                    ['field' => 'code', 'headerName' => 'Code'],
                    ['field' => 'name', 'headerName' => 'Segment Name'],
                    // DEC-270: editable here (owner 16-11)
                    ['field' => 'sales_waba_id', 'headerName' => __('vehicle.fields.sales_waba_id')],
                    ['field' => 'service_waba_id', 'headerName' => __('vehicle.fields.service_waba_id')],
                    ['field' => 'insurance_waba_id', 'headerName' => __('vehicle.fields.insurance_waba_id')],
                    ['field' => 'is_active', 'headerName' => 'Active'],
                    ['field' => 'action', 'headerName' => 'Actions'],
                ],
                'data' => $gridData,
            ],
        ]);
    }

    /** The edit form of one segment's WhatsApp number IDs (needs `veh.seg.ed`); code, name and status are shown read-only. */
    public function edit($id)
    {
        if (! backpack_user()->can('veh.seg.ed')) {
            abort(403, 'Unauthorized. You do not have permission to edit segments.');
        }

        $segment = Segment::findOrFail($id);

        return view('admin.vehicle.segment.edit', ['title' => 'Edit Segment - '.$segment->name, 'segment' => $segment]);
    }

    /** Save the three WhatsApp number IDs through SegmentService, the only write path (DEC-050 / DEC-270). */
    public function update(Request $request, $id)
    {
        if (! backpack_user()->can('veh.seg.ed')) {
            abort(403, 'Unauthorized. You do not have permission to edit segments.');
        }

        app(SegmentService::class)->update(Segment::findOrFail($id), $request->only(array_values(SegmentService::WABA_COLUMNS)));

        \Alert::success(__('vehicle.flash.segment_updated_successfully'))->flash();

        return redirect(backpack_url('vehicle/segment'));
    }
}
