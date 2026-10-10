<?php

namespace App\Http\Controllers\Admin\Vehicle\SubSegment;

use App\Models\Vehicle\Segment;
use App\Models\Vehicle\SubSegment;
use App\Services\Vehicle\SubSegmentService;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;

/** Vehicle → Sub-segments: list / form screens over SubSegmentService (DEC-050). */
class SubSegmentCrudController extends CrudController
{
    use ListOperation;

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
            $mapped['segment'] = $item->segment?->name ?? '—';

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
                ],
                'data' => $gridData,
            ],
        ]);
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
