<?php

namespace App\Http\Controllers\Admin\Utils\KeyValue;

use App\Models\Utilities\KeyValue\Keyvalue;
use App\Models\Utilities\KeyValue\KeywordMaster;
use App\Services\Utils\KeyvalueService;
use App\Support\Ui\RowAction;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Http\Controllers\Operations\CreateOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;
use Illuminate\Http\Request;

/** Utilities → Key Values: list / form screens over KeyvalueService (look-up values, DEC-050). */
class KeyValueCrudController extends CrudController
{
    use CreateOperation;
    use ListOperation;
    use UpdateOperation;

    /**
     * No dedicated "keyvalue.*" permission exists in xlr8_iam_permissions —
     * reuses "settings.*", the closest sibling system-utility concept, same
     * pairing as SystemSettingCrudController.
     */
    public function setup()
    {
        CRUD::setModel(Keyvalue::class);
        CRUD::setRoute(config('backpack.base.route_prefix').'/utils/key-value');
        CRUD::setEntityNameStrings('key-value', 'key-values');
    }

    protected function setupListOperation()
    {
        if (! backpack_user()->can('utl.settings.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view key values.');
        }

        $this->crud->setListView(
            'admin.utils.keyvalue.list'
        );
    }

    /** The key value list screen (needs `utl.settings.vw`). */
    public function index()
    {
        if (! backpack_user()->can('utl.settings.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view key values.');
        }

        $this->crud->setListView(
            'admin.utils.keyvalue.list'
        );

        $keyValues = Keyvalue::select([
            'id',
            'keyword_code',
            'code',
            'key',
            'value',
            'level',
            'status',
            'is_active',
        ])
            ->orderBy('id', 'desc')
            ->get();

        $gridData = $keyValues->map(function ($item, $index) {

            $mapped = $item->toArray();

            $mapped['serial_no'] = $index + 1;

            $mapped['status'] =
                $item->status == 1
                ? 'Active'
                : 'Inactive';

            $mapped['is_active'] =
                $item->is_active
                ? 'Active'
                : 'Inactive';

            $editUrl =
                backpack_url(
                    "utils/key-value/{$item->id}/edit"
                );

            $mapped['action'] = RowAction::group(RowAction::link('edit', $editUrl));   // DEC-118

            return $mapped;
        })->values();

        return view(
            'admin.utils.keyvalue.list',
            [
                'title' => 'Key Values',

                'gridConfig' => [

                    'columns' => [

                        ['field' => 'serial_no', 'headerName' => 'S.No.'],
                        ['field' => 'keyword_code', 'headerName' => 'Keyword Code'],
                        ['field' => 'code', 'headerName' => 'Code'],
                        ['field' => 'key', 'headerName' => 'Key'],
                        ['field' => 'value', 'headerName' => 'Value'],
                        ['field' => 'details', 'headerName' => 'Details'],
                        ['field' => 'level', 'headerName' => 'Level'],
                        ['field' => 'status', 'headerName' => 'Status'],
                        ['field' => 'is_active', 'headerName' => 'Active'],
                        ['field' => 'action', 'headerName' => 'Action'],
                    ],

                    'data' => $gridData,
                ],
            ]
        );
    }

    /** The new-key value form (needs `utl.settings.mg`). */
    public function create()
    {
        if (! backpack_user()->can('utl.settings.mg')) {
            abort(403, 'Unauthorized. You do not have permission to create key values.');
        }

        $this->crud->setCreateView(
            'admin.utils.keyvalue.create'
        );

        $keywordMasters =
            KeywordMaster::orderBy('keyword')
                ->get([
                    'code',
                    'keyword',
                ]);

        return view(
            'admin.utils.keyvalue.create',
            [
                'title' => 'Add Key Value',

                'keywordMasters' => $keywordMasters,
            ]
        );
    }

    /** Save a new key value from the form (needs `utl.settings.mg`). */
    public function store(Request $request)
    {
        if (! backpack_user()->can('utl.settings.mg')) {
            abort(403, 'Unauthorized. You do not have permission to create key values.');
        }

        // Every field rule lives in KeyvalueService (DEC-050/055).
        app(KeyvalueService::class)->create($request->all());

        \Alert::success(
            __('utils.flash.key_value_created_successfully')
        )->flash();

        return redirect(
            backpack_url('utils/key-value')
        );
    }

    /** The edit form of one key value (needs `utl.settings.mg`). */
    public function edit($id)
    {
        if (! backpack_user()->can('utl.settings.mg')) {
            abort(403, 'Unauthorized. You do not have permission to edit key values.');
        }

        $this->crud->setEditView(
            'admin.utils.keyvalue.edit'
        );

        $keyValue =
            Keyvalue::findOrFail($id);

        $keywordMasters =
            KeywordMaster::orderBy('keyword')
                ->get([
                    'code',
                    'keyword',
                ]);

        return view(
            'admin.utils.keyvalue.edit',
            [
                'title' => 'Edit Key Value',

                'keyValue' => $keyValue,

                'keywordMasters' => $keywordMasters,
            ]
        );
    }

    /** Save the changes to one key value (needs `utl.settings.mg`). */
    public function update(
        Request $request,
        $id
    ) {
        if (! backpack_user()->can('utl.settings.mg')) {
            abort(403, 'Unauthorized. You do not have permission to edit key values.');
        }

        $keyValue =
            Keyvalue::findOrFail($id);

        app(KeyvalueService::class)->update($keyValue, $request->all());

        \Alert::success(
            __('utils.flash.key_value_updated_successfully')
        )->flash();

        return redirect(
            backpack_url('utils/key-value')
        );
    }
}
