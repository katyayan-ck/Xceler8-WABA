<?php

namespace App\Http\Controllers\Admin\Org\PersonAddress;

use App\Models\Admin\PersonAddress;
use App\Support\Ui\RowAction;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Http\Controllers\Operations\DeleteOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;

/** Foundation → Person addresses: list / form screens over PersonAddressService. */
class PersonAddressCrudController extends CrudController
{
    use DeleteOperation;
    use ListOperation {
        search as traitSearch;
        showDetailsRow as traitShowDetailsRow;
    }

    /** The person address list data for the grid (Backpack search) (needs `org.prsn.vw`). */
    public function search()
    {
        if (! backpack_user()->can('org.prsn.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view person addresses.');
        }

        return $this->traitSearch();
    }

    /** The expandable detail row of one address (needs `org.prsn.vw`). */
    public function showDetailsRow($id)
    {
        if (! backpack_user()->can('org.prsn.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view person addresses.');
        }

        return $this->traitShowDetailsRow($id);
    }

    /**
     * No dedicated "ORG_PADR_*" permission exists — reuses "ORG_PRSN_*"
     * since this is a sub-resource of Person.
     */
    public function setup()
    {
        CRUD::setModel(PersonAddress::class);
        CRUD::setRoute(config('backpack.base.route_prefix').'/org/person-address');
        CRUD::setEntityNameStrings('person address', 'person addresses');
    }

    protected function setupListOperation()
    {
        if (! backpack_user()->can('org.prsn.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view person addresses.');
        }

        $this->crud->setListView('admin.org.person-address.list');
    }

    /** The person address list screen (needs `org.prsn.vw`). */
    public function index()
    {
        if (! backpack_user()->can('org.prsn.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view person addresses.');
        }

        $this->crud->setListView('admin.org.person-address.list');

        $addresses = PersonAddress::with('person')
            ->select([
                'id',
                'person_code',
                'address_type',
                'address_line_1',
                'address_line_2',
                'city',
                'state',
                'pincode',
                'country',
            ])
            ->orderBy('id', 'desc')
            ->get();

        $gridData = $addresses->map(function ($address, $index) {
            $mapped = $address->toArray();
            $mapped['serial_no'] = $index + 1;
            $mapped['type'] = $address->address_type;
            // "Primary" is encoded in address_type (see PersonAddress::makePrimary()).
            $mapped['is_primary'] = $address->address_type === 'Primary';
            $mapped['person_name'] = $address->person
                ? $address->person->first_name.' '.$address->person->last_name
                : '—';

            // Standalone create/edit is retired (DEC-037, BUG-154): edit on the Person screen,
            // whose inline address editing works.
            $mapped['action'] = $address->person
                ? RowAction::group(RowAction::link('open', backpack_url("org/person/{$address->person->id}/edit"), [], __('ui.tips.open_person')))   // DEC-118
                : '';

            return $mapped;
        })->values();

        return view('admin.org.person-address.list', [
            'title' => 'All Person Addresses',
            'gridConfig' => [
                'columns' => [
                    ['field' => 'serial_no',      'headerName' => 'S.No.'],
                    ['field' => 'person_name',    'headerName' => 'Person'],
                    ['field' => 'type',           'headerName' => 'Type'],
                    ['field' => 'address_line_1', 'headerName' => 'Address Line 1'],
                    ['field' => 'address_line_2', 'headerName' => 'Address Line 2'],
                    ['field' => 'city',           'headerName' => 'City'],
                    ['field' => 'state',          'headerName' => 'State'],
                    ['field' => 'pincode',        'headerName' => 'Pincode'],
                    ['field' => 'is_primary',     'headerName' => 'Primary'],
                    ['field' => 'action',         'headerName' => 'Actions'],
                ],
                'data' => $gridData,
            ],
        ]);
    }

    /** Delete one person address (needs `org.prsn.dl`). */
    public function destroy($id)
    {
        if (! backpack_user()->can('org.prsn.dl')) {
            abort(403, 'Unauthorized. You do not have permission to delete person addresses.');
        }

        return $this->crud->delete($id);
    }
}
