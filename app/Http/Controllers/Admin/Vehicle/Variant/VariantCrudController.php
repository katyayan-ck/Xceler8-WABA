<?php

namespace App\Http\Controllers\Admin\Vehicle\Variant;

use App\Models\Vehicle\SubSegment;
use App\Models\Vehicle\Variant;
use App\Models\Vehicle\VehicleModel;
use App\Services\Vehicle\VariantService;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;
use Illuminate\Http\Request;

/** Vehicle → Variants: list / form screens over VariantService (DEC-050), with completeness status. */
class VariantCrudController extends CrudController
{
    use ListOperation;

    /** Backpack set-up of the variant screens: model, route and entity names. */
    public function setup()
    {
        CRUD::setModel(Variant::class);
        CRUD::setRoute(config('backpack.base.route_prefix').'/vehicle/variant');
        CRUD::setEntityNameStrings('variant', 'variants');
    }

    protected function setupListOperation()
    {
        if (! backpack_user()->can('veh.var.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view variants.');
        }

        $this->crud->setListView('admin.vehicle.variant.list');
    }

    /** The variant list screen (needs `veh.var.vw`). */
    public function index()
    {
        if (! backpack_user()->can('veh.var.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view variants.');
        }

        $this->crud->setListView('admin.vehicle.variant.list');

        $variants = Variant::with([
            'segment',
            'subSegment',
            'vehicleModel',
            'permit',
            'fuelType',
            'bodyType',
            'bodyMake',
            'statusKkv',
        ])
            ->orderBy('id', 'desc')
            ->get();

        $gridData = $variants->map(function ($item, $index) {

            // 3.7 U4: attributes only — toArray() also serialised every eager-loaded relation into each row (5 MB pages);
            // the grid shows the relation names set below
            $mapped = $item->attributesToArray();

            $mapped['serial_no'] = $index + 1;

            $mapped['segment'] = $item->segment?->name ?? '—';
            $mapped['sub_segment'] = $item->subSegment?->name ?? '—';
            $mapped['model'] = $item->vehicleModel?->name ?? '—';

            $mapped['permit'] = $item->permit?->value ?? '-';
            $mapped['fuel_type'] = $item->fuelType?->value ?? '-';
            $mapped['body_type'] = $item->bodyType?->value ?? '-';
            $mapped['body_make'] = $item->bodyMake?->value ?? '-';
            $mapped['status'] = $item->statusKkv?->value ?? '-';

            $mapped['oem_name'] = $item->oem_name;
            $mapped['custom_name'] = $item->custom_name;
            $mapped['display_name'] = $item->display_name;

            $mapped['is_csd'] = $item->is_csd ? 'Yes' : 'No';
            $mapped['is_active'] = $item->is_active ? 'Active' : 'Inactive';

            return $mapped;

        })->values();

        $columns = [

            ['field' => 'serial_no', 'headerName' => 'S.No.'],

            ['field' => 'segment', 'headerName' => 'Segment'],
            ['field' => 'sub_segment', 'headerName' => 'Sub Segment'],
            ['field' => 'model', 'headerName' => 'Model'],

            ['field' => 'code', 'headerName' => 'Variant Code'],
            ['field' => 'oem_name', 'headerName' => 'OEM Name'],
            ['field' => 'custom_name', 'headerName' => 'Custom Name'],
            ['field' => 'display_name', 'headerName' => 'Display Name'],

            ['field' => 'taxi_price', 'headerName' => 'Taxi Price'],

            ['field' => 'permit', 'headerName' => 'Permit'],
            ['field' => 'fuel_type', 'headerName' => 'Fuel Type'],
            ['field' => 'body_type', 'headerName' => 'Body Type'],
            ['field' => 'body_make', 'headerName' => 'Body Make'],
            ['field' => 'status', 'headerName' => 'Status'],

            ['field' => 'seating_capacity', 'headerName' => 'Seats'],
            ['field' => 'wheels', 'headerName' => 'Wheels'],
            ['field' => 'gvw', 'headerName' => 'GVW'],
            ['field' => 'cc_capacity', 'headerName' => 'CC Capacity'],

            ['field' => 'transmission', 'headerName' => 'Transmission'],
            ['field' => 'drivetrain', 'headerName' => 'Drivetrain'],

            ['field' => 'is_csd', 'headerName' => 'CSD'],
            ['field' => 'csd_index', 'headerName' => 'CSD Index'],

            ['field' => 'is_active', 'headerName' => 'Active'],

        ];
        // 3.7 U4: send only what the grid shows (the page JS reads node.data[col.field] and nothing else)
        $keep = array_merge(['id'], array_column($columns, 'field'));
        $gridData = $gridData->map(fn (array $row) => array_intersect_key($row, array_flip($keep)))->values();

        return view('admin.vehicle.variant.list', [
            'title' => 'All Variants',
            'gridConfig' => [
                'columns' => $columns,

                'data' => $gridData,
            ],
        ]);
    }

    /** AJAX: the sub-segments of a segment (needs `veh.var.vw`). */
    public function getSubSegments(Request $request)
    {
        if (! backpack_user()->can('veh.var.vw')) {
            abort(403, 'Unauthorized.');   // DEC-106: the look-up follows its screen's permission
        }

        return SubSegment::where(
            'segment_code',
            $request->segment_code
        )
            ->where('is_active', 1)
            ->orderBy('name')
            ->get([
                'id',
                'code',
                'name',
            ]);
    }

    /** AJAX: the models of a sub-segment (needs `veh.var.vw`). */
    public function getModels(Request $request)
    {
        if (! backpack_user()->can('veh.var.vw')) {
            abort(403, 'Unauthorized.');   // DEC-106: the look-up follows its screen's permission
        }

        return VehicleModel::where(
            'segment_code',
            $request->segment_code
        )
            ->where(
                'sub_segment_code',
                $request->sub_segment_code
            )
            ->where('is_active', 1)
            ->orderBy('name')
            ->get([
                'code',
                'name',
            ]);
    }
}
