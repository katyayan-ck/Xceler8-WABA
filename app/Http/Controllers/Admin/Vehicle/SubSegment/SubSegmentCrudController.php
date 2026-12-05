<?php

namespace App\Http\Controllers\Admin\Vehicle\SubSegment;

use App\Models\Vehicle\Segment;
use App\Models\Vehicle\SubSegment;
use App\Models\Vehicle\VehicleModel;
use App\Services\Vehicle\SubSegmentService;
use App\Support\Ui\RowAction;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Http\Controllers\Operations\CreateOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\DeleteOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;
use Illuminate\Http\Request;

/** Vehicle → Sub-segments: list / form screens over SubSegmentService (DEC-050). */
class SubSegmentCrudController extends CrudController
{
    use CreateOperation;
    use DeleteOperation;
    use ListOperation;
    use UpdateOperation;

    /** Backpack set-up of the sub segment screens: model, route and entity names. */
    public function setup()
    {
        CRUD::setModel(SubSegment::class);
        CRUD::setRoute(config('backpack.base.route_prefix').'/vehicle/sub-segment');
        CRUD::setEntityNameStrings('sub segment', 'sub segments');
    }

    /**
     * No dedicated "subsegment.*" permission exists in xlr8_iam_permissions —
     * this reuses "segment.*" throughout, since sub-segments are managed as
     * part of segment administration in this app (same as how
     * SegmentCrudController::edit() already reads/writes SubSegment rows).
     */
    protected function setupListOperation()
    {
        if (! backpack_user()->can('veh.seg.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view sub segments.');
        }

        $this->crud->setListView('admin.vehicle.sub-segment.list');
    }

    /** The sub segment list screen (needs `veh.seg.vw`). */
    public function index()
    {
        if (! backpack_user()->can('veh.seg.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view sub segments.');
        }

        $this->crud->setListView('admin.vehicle.sub-segment.list');

        $subsegments = SubSegment::orderBy('id', 'desc')->get();

        $gridData = $subsegments->map(function ($item, $index) {
            $mapped = $item->toArray();
            $mapped['serial_no'] = $index + 1;
            $mapped['segment'] = $item->segment->name ?? '—';

            $editUrl = backpack_url("vehicle/sub-segment/{$item->id}/edit");

            $mapped['action'] = RowAction::group(RowAction::link('edit', $editUrl));   // DEC-118

            $mapped['is_active'] = $item->is_active ? 'Active' : 'Inactive';

            return $mapped;
        })->values();

        return view('admin.vehicle.sub-segment.list', [
            'title' => 'All Sub Segments',
            'gridConfig' => [
                'columns' => [
                    ['field' => 'serial_no',   'headerName' => 'S.No.'],
                    ['field' => 'code',        'headerName' => 'Code'],
                    ['field' => 'name',        'headerName' => 'Sub Segment Name'],
                    ['field' => 'segment',     'headerName' => 'Segment'],
                    ['field' => 'description', 'headerName' => 'Description'],
                    ['field' => 'is_active',   'headerName' => 'Active'],
                    ['field' => 'action',      'headerName' => 'Actions'],
                ],
                'data' => $gridData,
            ],
        ]);
    }

    /** The edit form of one sub segment (needs `veh.seg.ed`). */
    public function edit($id)
    {
        if (! backpack_user()->can('veh.seg.ed')) {
            abort(403, 'Unauthorized. You do not have permission to edit sub segments.');
        }

        $this->crud->setEditView('admin.vehicle.sub-segment.edit');

        $subsegment = SubSegment::with('segment')->findOrFail($id);

        $activeModels = VehicleModel::where(
            'sub_segment_code',
            $subsegment->code
        )
            ->where('is_active', 1)
            ->pluck('name')
            ->toArray();

        return view('admin.vehicle.sub-segment.edit', [
            'title' => 'Edit Sub Segment - '.$subsegment->name,
            'subsegment' => $subsegment,
            'segments' => Segment::orderBy('name')->get(),
            'activeModels' => $activeModels,
        ]);
    }

    /** Update through SubSegmentService, the only write path (DEC-050). */
    public function update(Request $request, $id)
    {
        if (! backpack_user()->can('veh.seg.ed')) {
            abort(403, 'Unauthorized. You do not have permission to edit sub segments.');
        }

        app(SubSegmentService::class)->update(SubSegment::findOrFail($id), $request->all());

        \Alert::success(__('vehicle.flash.sub_segment_updated_successfully'))->flash();

        return redirect(backpack_url('vehicle/sub-segment'));
    }

    /** The new-sub segment form (needs `veh.seg.cr`). */
    public function create()
    {
        if (! backpack_user()->can('veh.seg.cr')) {
            abort(403, 'Unauthorized. You do not have permission to create sub segments.');
        }

        $this->crud->setCreateView('admin.vehicle.sub-segment.create');

        return view('admin.vehicle.sub-segment.create', [
            'title' => 'Add New Sub Segment',
            'segments' => Segment::query()->where('is_active', true)->orderBy('name')->get(['code', 'name']),
        ]);
    }

    /** Create through SubSegmentService, the only write path (DEC-050). */
    public function store(Request $request)
    {
        if (! backpack_user()->can('veh.seg.cr')) {
            abort(403, 'Unauthorized. You do not have permission to create sub segments.');
        }

        app(SubSegmentService::class)->create($request->all());

        \Alert::success(__('vehicle.flash.sub_segment_created_successfully'))->flash();

        return redirect(backpack_url('vehicle/sub-segment'));
    }

    protected function setupCreateOperation()
    {
        if (! backpack_user()->can('veh.seg.cr')) {
            abort(403, 'Unauthorized. You do not have permission to create sub segments.');
        }
    }

    /** Delete one sub segment (needs `veh.seg.dl`). */
    public function destroy($id)
    {
        if (! backpack_user()->can('veh.seg.dl')) {
            abort(403, 'Unauthorized. You do not have permission to delete sub segments.');
        }

        return $this->crud->delete($id);
    }

    /** AJAX: the sub-segments of a segment (needs `veh.seg.vw`). */
    public function getSubSegmentsBySegment($segmentCode)
    {
        if (! backpack_user()->can('veh.seg.vw')) {
            abort(403, 'Unauthorized.');   // DEC-106: the look-up follows its screen's permission
        }

        return SubSegment::where('segment_code', $segmentCode)
            ->orderBy('name')
            ->get(['id', 'name']);
    }
}
