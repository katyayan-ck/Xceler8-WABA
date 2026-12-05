<?php

namespace App\Http\Controllers\Admin\Vehicle\Variant;

use App\Models\Vehicle\SubSegment;
use App\Models\Vehicle\Variant;
use App\Models\Vehicle\VehicleModel;
use App\Services\OrgService;
use App\Services\Vehicle\Pricing\Prices\PriceGroups;
use App\Services\Vehicle\VariantService;
use App\Services\Vehicle\VehicleService;
use App\Support\Ui\RowAction;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Http\Controllers\Operations\CreateOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\DeleteOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;
use Illuminate\Http\Request;

/** Vehicle → Variants: list / form screens over VariantService (DEC-050), with completeness status. */
class VariantCrudController extends CrudController
{
    use CreateOperation;
    use DeleteOperation;
    use ListOperation;
    use UpdateOperation;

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

        // 3.7 U4 / report A4: only the columns the grid shows (+ the relation keys), relations read with getRelation()
        // (the magic property cost ~0.4 s over 3.4k rows × 8 relations), and the Actions cell built in the browser from
        // one template — it was ~250 bytes of identical HTML per row (a quarter of the page)
        $variants = Variant::query()
            ->select(['id', 'code', 'oem_name', 'custom_name', 'display_name', 'taxi_price', 'seating_capacity', 'wheels',
                'gvw', 'cc_capacity', 'transmission', 'drivetrain', 'is_csd', 'csd_index', 'colours', 'color', 'color_code', 'full_codes',
                'segment_code', 'sub_segment_code', 'model_code', 'permit_id', 'fuel_type_id', 'body_type_id', 'body_make_id', 'status_id'])
            ->with(['segment', 'subSegment', 'vehicleModel', 'permit', 'fuelType', 'bodyType', 'bodyMake', 'statusKkv'])
            ->orderBy('id', 'desc')
            ->get();

        $gridData = $variants->map(function (Variant $item, int $index) {
            $mapped = $item->attributesToArray();

            $mapped['serial_no'] = $index + 1;

            $mapped['segment'] = $item->getRelation('segment')->name ?? '—';
            $mapped['sub_segment'] = $item->getRelation('subSegment')->name ?? '—';
            $mapped['model'] = $item->getRelation('vehicleModel')->name ?? '—';

            $mapped['permit'] = $item->getRelation('permit')->value ?? '-';
            $mapped['fuel_type'] = $item->getRelation('fuelType')->value ?? '-';
            $mapped['body_type'] = $item->getRelation('bodyType')->value ?? '-';
            $mapped['body_make'] = $item->getRelation('bodyMake')->value ?? '-';
            $mapped['status'] = $item->getRelation('statusKkv')->value ?? '-';

            // DEC-248: the colours from the `colours` column (names only on screen) and their count
            $colours = PriceGroups::parse($item->colours) ?: [(string) $item->color_code => (string) ($item->color ?: $item->color_code)];
            $mapped['colours'] = implode(', ', array_filter($colours));
            $mapped['colour_count'] = count(array_filter($colours));

            $mapped['is_csd'] = $item->is_csd ? 'Yes' : 'No';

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
            ['field' => 'colours', 'headerName' => 'Colours'],
            ['field' => 'colour_count', 'headerName' => 'Colour Count'],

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

            ['field' => 'action', 'headerName' => 'Actions'],
        ];
        // 3.7 U4: send only what the grid shows (the page JS reads node.data[col.field] and nothing else)
        $keep = array_merge(['id'], array_column($columns, 'field'));
        $gridData = $gridData->map(fn (array $row) => array_intersect_key($row, array_flip($keep)))->values();

        return view('admin.vehicle.variant.list', [
            'title' => 'All Variants',
            'gridConfig' => [
                'columns' => $columns,

                'data' => $gridData,
                // DEC-118 row actions, one copy: the page puts each row's id in place of __ID__
                'actionTemplate' => (string) RowAction::group(RowAction::link('edit', backpack_url('vehicle/variant/__ID__/edit'))),
            ],
        ]);
    }

    /** Create through VariantService, the only write path (DEC-050). */
    public function store(Request $request)
    {
        if (! backpack_user()->can('veh.var.cr')) {
            abort(403, 'Unauthorized. You do not have permission to create variants.');
        }

        app(VariantService::class)->create($request->all());

        \Alert::success(__('vehicle.flash.variant_created_successfully'))->flash();

        return redirect(backpack_url('vehicle/variant'));
    }

    /** The edit form of one variant (needs `veh.var.ed`). */
    public function edit($id)
    {
        if (! backpack_user()->can('veh.var.ed')) {
            abort(403, 'Unauthorized. You do not have permission to edit variants.');
        }

        $variant = Variant::findOrFail($id);

        $subSegments = SubSegment::where(
            'segment_code',
            $variant->segment_code
        )
            ->where('is_active', 1)
            ->orderBy('name')
            ->get();

        $models = VehicleModel::where(
            'segment_code',
            $variant->segment_code
        )
            ->where(
                'sub_segment_code',
                $variant->sub_segment_code
            )
            ->where('is_active', 1)
            ->orderBy('name')
            ->get();

        return view('admin.vehicle.variant.edit', [

            'variant' => $variant,

            'segments' => OrgService::segments(),

            'subSegments' => $subSegments,

            'models' => $models,

        ] + $this->keywordLists($variant));
    }

    /** Update through VariantService, the only write path (DEC-050). */
    public function update(Request $request, $id)
    {
        if (! backpack_user()->can('veh.var.ed')) {
            abort(403, 'Unauthorized. You do not have permission to edit variants.');
        }

        app(VariantService::class)->update(Variant::findOrFail($id), $request->all());

        \Alert::success(__('vehicle.flash.variant_updated_successfully'))->flash();

        return redirect(backpack_url('vehicle/variant'));
    }

    /** The new-variant form (needs `veh.var.cr`). */
    public function create()
    {
        if (! backpack_user()->can('veh.var.cr')) {
            abort(403, 'Unauthorized. You do not have permission to create variants.');
        }

        $this->crud->setCreateView('admin.vehicle.variant.create');

        return view('admin.vehicle.variant.create', [

            'title' => 'Add New Variant',

            'segments' => OrgService::segments(),

        ] + $this->keywordLists(null));
    }

    /**
     * DEC-275 (owner 19-11): every variant field that has a key-value list is a dropdown from it — one entry per value
     * (any duplicate such as AUTOMATIC / AUTOMATIC_1 shown once — the known ones merged by DEC-279), the stored value kept when it is a duplicate or not in
     * the list. Id columns are keyed by key-value id, Transmission / Drivetrain by code (stored as text).
     *
     * @return array<string, mixed>
     */
    private function keywordLists(?Variant $variant): array
    {
        $vehicles = app(VehicleService::class);
        $text = fn (string $keyword, ?string $value) => [
            $vehicles->keywordTextOptions($keyword, $value),
            $value === null || trim($value) === '' ? null : ($vehicles->keywordCode($keyword, $value) ?? $value),
        ];
        [$transmissions, $transmission] = $text('TRANSMISSION', $variant?->transmission);
        [$drivetrains, $drivetrain] = $text('DRIVETRAIN', $variant?->drivetrain);

        return [
            'permits' => $vehicles->keywordIdOptions('PERMIT', $variant?->permit_id),
            'fuelTypes' => $vehicles->keywordIdOptions('FUEL_TYPE', $variant?->fuel_type_id),
            'bodyTypes' => $vehicles->keywordIdOptions('BODY_TYPE', $variant?->body_type_id),
            'bodyMakes' => $vehicles->keywordIdOptions('BODY_MAKE', $variant?->body_make_id),
            'statuses' => $vehicles->keywordIdOptions('VEHICLE_STATUS', $variant?->status_id),
            'transmissions' => $transmissions, 'transmissionValue' => $transmission,
            'drivetrains' => $drivetrains, 'drivetrainValue' => $drivetrain,
            'taxiPrices' => ['YES' => 'Yes', 'NO' => 'No'],
        ];
    }

    /** Delete one variant (needs `veh.var.dl`). */
    public function destroy($id)
    {
        if (! backpack_user()->can('veh.var.dl')) {
            abort(403, 'Unauthorized. You do not have permission to delete variants.');
        }

        return $this->crud->delete($id);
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
