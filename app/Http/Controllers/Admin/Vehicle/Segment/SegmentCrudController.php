<?php

namespace App\Http\Controllers\Admin\Vehicle\Segment;

use App\Models\Vehicle\Segment;
use App\Services\Vehicle\SegmentService;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;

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

        $gridData = $segments->map(function ($segment, $index) {
            $mapped = $segment->toArray();
            $mapped['serial_no'] = $index + 1;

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
                    ['field' => 'is_active', 'headerName' => 'Active'],
                ],
                'data' => $gridData,
            ],
        ]);
    }
}
