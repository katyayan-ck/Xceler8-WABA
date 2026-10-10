<?php

namespace App\Http\Controllers\Admin\Vehicle\Model;

use App\Models\Vehicle\SubSegment;
use App\Models\Vehicle\VehicleModel;
use App\Services\Vehicle\VehicleModelService;
use Backpack\CRUD\app\Http\Controllers\CrudController;

/** Vehicle → Models: list / form screens over VehicleModelService (DEC-050). */
class VehicleModelCrudController extends CrudController
{
    /**
     * NOTE: unlike every other controller touched in this rollout, this one uses
     * no Backpack Operation traits at all and is wired via fully manual routes in
     * routes/backpack/vehicle/model.php (not Route::crud()). Preserved that shape exactly.
     */
    public function setup()
    {
        $this->crud->setModel(VehicleModel::class);
        $this->crud->setRoute(config('backpack.base.route_prefix').'/vehicle/model');
        $this->crud->setEntityNameStrings('vehicle model', 'vehicle models');
    }

    protected function setupListOperation()
    {
        if (! backpack_user()->can('veh.mdl.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view vehicle models.');
        }

        $this->crud->setListView('admin.vehicle.vehicle-model.list');
    }

    /** The vehicle model list screen (needs `veh.mdl.vw`). */
    public function index()
    {
        if (! backpack_user()->can('veh.mdl.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view vehicle models.');
        }

        $this->crud->setListView('admin.vehicle.vehicle-model.list');

        $models = VehicleModel::with(['segment', 'subSegment'])
            ->orderBy('id', 'desc')
            ->get();

        $gridData = $models->map(function ($model, $index) {
            $mapped = $model->toArray();
            $mapped['serial_no'] = $index + 1;
            $mapped['segment'] = $model->segment?->name ?? '—';
            $mapped['sub_segment'] = $model->subSegment?->name ?? '—';

            $mapped['is_active'] = $model->is_active ? 'Active' : 'Inactive';

            return $mapped;
        })->values();

        return view('admin.vehicle.vehicle-model.list', [
            'title' => 'All Vehicle Models',
            'gridConfig' => [
                'columns' => [
                    ['field' => 'serial_no', 'headerName' => 'S.No.'],
                    ['field' => 'segment', 'headerName' => 'Segment'],
                    ['field' => 'sub_segment', 'headerName' => 'Sub Segment'],
                    ['field' => 'name', 'headerName' => 'Model Name'],
                    ['field' => 'oem_name', 'headerName' => 'OEM Name'],
                    ['field' => 'custom_name', 'headerName' => 'Custom Name'],
                    ['field' => 'description', 'headerName' => 'Description'],
                    ['field' => 'is_active', 'headerName' => 'Active'],
                ],
                'data' => $gridData,
            ],
        ]);
    }

    /**
     * NOTE: routes/backpack/vehicle/model.php registered a DELETE route pointing at
     *
     * @destroy, but no destroy() method has ever existed on this controller
     * (confirmed in the file before this session touched it) — that route
     * would throw "method does not exist" if hit. Not added here; this batch
     * only wires permissions/FormRequest onto what already exists. Flagged in
     * ai-findings-20-09-2026.md rather than silently inventing new behavior.
     */
    public function getSubSegmentsBySegment($segmentCode)
    {
        if (! backpack_user()->can('veh.mdl.vw')) {
            abort(403, 'Unauthorized.');   // DEC-106: the look-up follows its screen's permission
        }

        return SubSegment::where('segment_code', $segmentCode)
            ->where('is_active', 1)
            ->orderBy('name')
            ->get(['code', 'name']);
    }
}
