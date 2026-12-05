<?php

namespace App\Http\Controllers\Admin\Utils\KeywordMaster;

use App\Models\Utilities\KeyValue\KeywordMaster;
use App\Services\Utils\KeywordMasterService;
use App\Support\Ui\RowAction;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Http\Controllers\Operations\CreateOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;
use Illuminate\Http\Request;

/** Utilities → Keyword Master: list / form screens over KeywordMasterService (look-up keywords, DEC-050). */
class KeywordMasterCrudController extends CrudController
{
    use CreateOperation;
    use ListOperation;
    use UpdateOperation;

    /**
     * No dedicated "keyword_master.*" permission exists — reuses
     * "settings.*", same pairing as KeyValueCrudController.
     */
    public function setup()
    {
        CRUD::setModel(KeywordMaster::class);
        CRUD::setRoute(config('backpack.base.route_prefix').'/utils/keyword-master');
        CRUD::setEntityNameStrings('keyword', 'keywords');
    }

    protected function setupListOperation()
    {
        if (! backpack_user()->can('utl.settings.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view keywords.');
        }

        $this->crud->setListView('admin.utils.keyword-master.list');
    }

    /** The keyword master list screen (needs `utl.settings.vw`). */
    public function index()
    {
        if (! backpack_user()->can('utl.settings.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view keywords.');
        }

        $this->crud->setListView('admin.utils.keyword-master.list');

        $keywords = KeywordMaster::select([
            'id',
            'code',
            'keyword',
            'description',
            'details',
            'status',
            'is_recursive',
            'is_active',
        ])
            ->orderBy('id', 'desc')
            ->get();

        $gridData = $keywords->map(function ($item, $index) {

            $mapped = $item->toArray();

            $mapped['serial_no'] = $index + 1;

            $mapped['is_active'] =
                $item->is_active ? 'Active' : 'Inactive';

            $mapped['is_recursive'] =
                $item->is_recursive ? 'Yes' : 'No';

            $mapped['status'] =
                $item->status == 1
                ? 'Active'
                : 'Inactive';

            $editUrl =
                backpack_url("utils/keyword-master/{$item->id}/edit");

            $mapped['action'] = RowAction::group(RowAction::link('edit', $editUrl));   // DEC-118

            return $mapped;
        })->values();

        return view('admin.utils.keyword-master.list', [
            'title' => 'Keyword Master',
            'gridConfig' => [
                'columns' => [
                    ['field' => 'serial_no', 'headerName' => 'S.No.'],
                    ['field' => 'code', 'headerName' => 'Code'],
                    ['field' => 'keyword', 'headerName' => 'Keyword'],
                    ['field' => 'description', 'headerName' => 'Description'],
                    ['field' => 'details', 'headerName' => 'Details'],
                    ['field' => 'status', 'headerName' => 'Status'],
                    ['field' => 'is_recursive', 'headerName' => 'Recursive'],
                    ['field' => 'is_active', 'headerName' => 'Active'],
                    ['field' => 'action', 'headerName' => 'Action'],
                ],
                'data' => $gridData,
            ],
        ]);
    }

    /** The new-keyword master form (needs `utl.settings.mg`). */
    public function create()
    {
        if (! backpack_user()->can('utl.settings.mg')) {
            abort(403, 'Unauthorized. You do not have permission to create keywords.');
        }

        $this->crud->setCreateView(
            'admin.utils.keyword-master.create'
        );

        return view(
            'admin.utils.keyword-master.create',
            [
                'title' => 'Add Keyword',
            ]
        );
    }

    /** Save a new keyword master from the form (needs `utl.settings.mg`). */
    public function store(Request $request)
    {
        if (! backpack_user()->can('utl.settings.mg')) {
            abort(403, 'Unauthorized. You do not have permission to create keywords.');
        }

        // Every field rule lives in KeywordMasterService (DEC-050/055).
        app(KeywordMasterService::class)->create($request->all());

        \Alert::success(
            __('utils.flash.keyword_created_successfully')
        )->flash();

        return redirect(
            backpack_url('utils/keyword-master')
        );
    }

    /** The edit form of one keyword master (needs `utl.settings.mg`). */
    public function edit($id)
    {
        if (! backpack_user()->can('utl.settings.mg')) {
            abort(403, 'Unauthorized. You do not have permission to edit keywords.');
        }

        $this->crud->setEditView(
            'admin.utils.keyword-master.edit'
        );

        $keyword =
            KeywordMaster::findOrFail($id);

        return view(
            'admin.utils.keyword-master.edit',
            [
                'title' => 'Edit Keyword',

                'keywordMaster' => $keyword,
            ]
        );
    }

    /** Save the changes to one keyword master (needs `utl.settings.mg`). */
    public function update(
        Request $request,
        $id
    ) {
        if (! backpack_user()->can('utl.settings.mg')) {
            abort(403, 'Unauthorized. You do not have permission to edit keywords.');
        }

        $keyword =
            KeywordMaster::findOrFail($id);

        app(KeywordMasterService::class)->update($keyword, $request->all());

        \Alert::success(
            __('utils.flash.keyword_updated_successfully')
        )->flash();

        return redirect(
            backpack_url('utils/keyword-master')
        );
    }
}
