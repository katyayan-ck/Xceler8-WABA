<?php

namespace App\Http\Controllers\Admin\Vehicle\Segment;

use App\Models\Vehicle\Segment;
use App\Models\Vehicle\SubSegment;
use App\Services\Vehicle\SegmentService;
use App\Support\Ui\RowAction;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Http\Controllers\Operations\CreateOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\DeleteOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;
use Illuminate\Http\Request;

/** Vehicle → Segments: list / form screens over SegmentService (DEC-050). */
class SegmentCrudController extends CrudController
{
    use CreateOperation;
    use DeleteOperation;
    use ListOperation;
    use UpdateOperation;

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

        $gridData = $segments->map(function ($segment, $index) {
            $mapped = $segment->toArray();
            $mapped['serial_no'] = $index + 1;

            $editUrl = backpack_url("vehicle/segment/{$segment->id}/edit");

            $mapped['action'] = RowAction::group(RowAction::link('edit', $editUrl));   // DEC-118

            $mapped['is_active'] = $segment->is_active ? 'Active' : 'Inactive';

            return $mapped;
        })->values();

        return view('admin.vehicle.segment.list', [
            'title' => 'All Segments',
            'gridConfig' => [
                'columns' => [
                    ['field' => 'serial_no', 'headerName' => 'S.No.'],
                    ['field' => 'code', 'headerName' => 'Code'],
                    ['field' => 'name', 'headerName' => 'Segment Name'],
                    // DEC-270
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

    /** The edit form of one segment (needs `veh.seg.ed`). */
    public function edit($id)
    {
        if (! backpack_user()->can('veh.seg.ed')) {
            abort(403, 'Unauthorized. You do not have permission to edit segments.');
        }

        $this->crud->setEditView('admin.vehicle.segment.edit');

        $segment = Segment::findOrFail($id);

        $activeSubSegments = SubSegment::where(
            'segment_code',
            $segment->code
        )
            ->where('is_active', 1)
            ->pluck('name')
            ->toArray();

        return view('admin.vehicle.segment.edit', [
            'title' => 'Edit Segment - '.$segment->name,
            'segment' => $segment,
            'activeSubSegments' => $activeSubSegments,
        ]);
    }

    /** Update through SegmentService, the only write path (DEC-050). */
    public function update(Request $request, $id)
    {
        if (! backpack_user()->can('veh.seg.ed')) {
            abort(403, 'Unauthorized. You do not have permission to edit segments.');
        }

        app(SegmentService::class)->update(Segment::findOrFail($id), $request->all());

        \Alert::success(__('vehicle.flash.segment_updated_successfully'))->flash();

        return redirect(backpack_url('vehicle/segment'));
    }

    /** The new-segment form (needs `veh.seg.cr`). */
    public function create()
    {
        if (! backpack_user()->can('veh.seg.cr')) {
            abort(403, 'Unauthorized. You do not have permission to create segments.');
        }

        $this->crud->setCreateView('admin.vehicle.segment.create');

        return view('admin.vehicle.segment.create', [
            'title' => 'Add New Segment',
        ]);
    }

    /** Create through SegmentService, the only write path (DEC-050). */
    public function store(Request $request)
    {
        if (! backpack_user()->can('veh.seg.cr')) {
            abort(403, 'Unauthorized. You do not have permission to create segments.');
        }

        app(SegmentService::class)->create($request->all());

        \Alert::success(__('vehicle.flash.segment_created_successfully'))->flash();

        return redirect(backpack_url('vehicle/segment'));
    }

    protected function setupCreateOperation()
    {
        if (! backpack_user()->can('veh.seg.cr')) {
            abort(403, 'Unauthorized. You do not have permission to create segments.');
        }
    }

    /** Delete one segment (needs `veh.seg.dl`). */
    public function destroy($id)
    {
        if (! backpack_user()->can('veh.seg.dl')) {
            abort(403, 'Unauthorized. You do not have permission to delete segments.');
        }

        return $this->crud->delete($id);
    }
}
