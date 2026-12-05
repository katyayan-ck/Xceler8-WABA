@extends(backpack_view('blank'))

@section('header')
@endsection

@section('content')

<div class="row">
    <div class="col-12">
        <div class="card">


            <div
                class="card-header bg-gradient-primary d-flex justify-content-between align-items-center flex-nowrap flex-md-nowrap flex-wrap gap-3">

                <h2 class="card-title mb-0 fw-bold text-body text-nowrap">
                    {{ $title ?? 'Keyword Master' }}
                </h2>

                <div class="d-flex align-items-center gap-3 flex-nowrap">

                    <a href="{{ backpack_url('utils/keyword-master/create') }}" class="btn btn-blue btn-sm fw-bold shadow-sm">

                        <i class="la la-plus me-1"></i>
                        Add New Keyword

                    </a>

                </div>
            </div>

            <div class="card-body p-0 xl-grid-host">

                <div
                    class="d-flex justify-content-between align-items-center flex-wrap gap-3 p-3 border-bottom bg-surface">

                    <div class="d-flex align-items-center gap-2 flex-nowrap">

                        <input type="text" id="quickFilter" class="form-control w-100 w-md-auto xl-toolbar-search" placeholder="Smart Search...">

                        <button id="resetAll" class="btn btn-outline-danger btn-sm text-nowrap">

                            Reset

                        </button>

                    </div>

                    <div class="d-flex gap-2 flex-nowrap justify-content-center">

                        <button id="btnDefaultHeaders" class="btn btn-secondary btn-sm text-nowrap">

                            Default Headers

                        </button>

                        <div class="position-relative d-inline-block">

                            <button id="btnCustomiseHeaders" class="btn btn-danger btn-sm text-nowrap">

                                Customise Headers

                            </button>

                            <div id="columnBubble" class="xl-col-bubble">

                                <div class="d-flex justify-content-between align-items-center px-2 py-1 border-bottom">

                                    <strong class="small">
                                        Customise Headers
                                    </strong>

                                    <button id="closeColumnBubble" class="btn btn-sm btn-link text-danger p-0">

                                        ✕
                                    </button>

                                </div>

                                <div class="xl-col-bubble-body">
                                    <table class="table table-sm mb-0">
                                        <tbody id="columnBubbleBody"></tbody>
                                    </table>
                                </div>

                            </div>

                        </div>

                        <button id="btnAllHeaders" class="btn btn-primary btn-sm text-nowrap">

                            All Headers

                        </button>

                    </div>


                    <div class="d-flex gap-2 flex-nowrap">
                        <button id="exportCsv" class="btn btn-sm btn-outline-success">
                            <i class="la la-file-excel" aria-hidden="true"></i><span>Excel</span>
                        </button>

                        <button id="exportPdf" class="btn btn-sm btn-outline-danger">
                            <i class="la la-file-pdf" aria-hidden="true"></i><span>PDF</span>
                        </button>
                    </div>

                </div>

                <div id="myGrid" class="ag-theme-quartz xl-grid xl-grid-page"></div>

            </div>
        </div>
    </div>


</div>
@endsection

@push('after_scripts')

<x-ui.ag-grid-script />
@basset('https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js')
@basset('https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js')
@basset('https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.29/jspdf.plugin.autotable.min.js')

<script>
    const ALL_COLUMNS = @json($gridConfig['columns'] ?? []);

let gridApi;

const DEFAULT_FIELDS = [

    'serial_no',
    'code',
    'keyword',
    'description',
    'details',
    'status',
    'is_recursive',
    'is_active',
    'action'
];

const columnDefs = [

    ...ALL_COLUMNS.filter(col =>
        [
            'serial_no',
            'code',
            'keyword'
        ].includes(col.field)
    ).map(col => {

        if (
            ['serial_no', 'code']
            .includes(col.field)
        ) {
            col.pinned = 'left';
        }

        return col;
    }),

    ...ALL_COLUMNS.filter(col =>
        [
            'description',
            'details',
            'status',
            'is_recursive',
            'is_active'
        ].includes(col.field)
    ),

    ...ALL_COLUMNS.filter(col =>
        ['action'].includes(col.field)
    ).map(col => {

        col.pinned = 'right';
        col.width = 140;
        col.sortable = false;
        col.filter = false;
        col.cellRenderer = 'htmlRenderer';

        return col;
    })
];

const gridOptions = {

    columnDefs,

    rowData: @json($gridConfig['data'] ?? []),

    pagination: true,

    paginationPageSize: 50,

    rowHeight: 28,

    animateRows: true,

    defaultColDef: {

        sortable: true,

        filter: true,

        resizable: true,

        headerClass: 'center-header',

        cellStyle: {
            textAlign: 'center'
        }
    },

    components: {

        htmlRenderer: params =>
            params.value || ''
    },

    onGridReady: params => {

        gridApi = params.api;

        const defaultFields = [

            'serial_no',
            'code',
            'keyword',
            'description',
            'details',
            'status',
            'is_recursive',
            'is_active',
            'action'
        ];

        const allCols =
            gridApi
            .getAllGridColumns()
            .map(col => col.getColId());

        gridApi.setColumnsVisible(
            allCols,
            false
        );

        gridApi.setColumnsVisible(
            defaultFields,
            true
        );

        setTimeout(() =>
            gridApi.autoSizeAllColumns(),
            300
        );
    }
};

document.addEventListener('DOMContentLoaded', () => {

    const customiseBtn =
    document.getElementById('btnCustomiseHeaders');

    const allBtn =
        document.getElementById('btnAllHeaders');

    document
.getElementById('btnDefaultHeaders')
.addEventListener('click', () => {

    const defaultFields = [

        'serial_no',
        'code',
        'keyword',
        'description',
        'details',
        'is_recursive',
        'is_active',
        'action'
    ];

    const allCols =
        gridApi.getAllGridColumns()
            .map(c => c.getColId());

    gridApi.setColumnsVisible(
        allCols,
        false
    );

    gridApi.setColumnsVisible(
        defaultFields,
        true
    );

    setTimeout(() =>
        gridApi.autoSizeAllColumns(),
        200
    );
});

    const bubble =
        document.getElementById('columnBubble');

    const bubbleBody =
        document.getElementById('columnBubbleBody');

const closeBubble =
    document.getElementById('closeColumnBubble');

    const defaultBtn =
    document.getElementById('btnDefaultHeaders');

    const gridDiv =
        document.querySelector('#myGrid');

    agGrid.createGrid(
        gridDiv,
        gridOptions
    );

    customiseBtn.addEventListener('click', () => {

    bubble.style.display =
        bubble.style.display === 'block'
        ? 'none'
        : 'block';

    bubbleBody.innerHTML = '';

    ALL_COLUMNS.forEach(col => {

        const checked =
            gridApi.getColumn(col.field)?.isVisible()
            ? 'checked'
            : '';

        bubbleBody.innerHTML += `
            <tr>
                <td>
                    <input
                        type="checkbox"
                        class="column-toggle"
                        data-field="${col.field}"
                        ${checked}>
                </td>
                <td>${col.headerName}</td>
            </tr>
        `;
    });

    document
        .querySelectorAll('.column-toggle')
        .forEach(cb => {

            cb.addEventListener('change', function () {

                gridApi.setColumnsVisible(
                    [this.dataset.field],
                    this.checked
                );

            });

        });

});

    closeBubble.addEventListener('click', () => {

    bubble.style.display = 'none';

});

allBtn.addEventListener('click', () => {

    const allCols =
        gridApi
        .getAllGridColumns()
        .map(col => col.getColId());

    gridApi.setColumnsVisible(
        allCols,
        true
    );

});

defaultBtn.addEventListener('click', () => {

    const allCols =
        gridApi
        .getAllGridColumns()
        .map(col => col.getColId());

    gridApi.setColumnsVisible(
        allCols,
        false
    );

    gridApi.setColumnsVisible(
        DEFAULT_FIELDS,
        true
    );

});

    document
        .getElementById('quickFilter')
        .addEventListener('input', e => {

            gridApi.setGridOption(
                'quickFilterText',
                e.target.value
            );

        });

    document
        .getElementById('resetAll')
        .addEventListener('click', () => {

            gridApi.setFilterModel(null);

            document
                .getElementById('quickFilter')
                .value = '';

            gridApi.setGridOption(
                'quickFilterText',
                ''
            );

            gridApi.setSortModel(null);
        });
    function openColumnBubble() {

    const bubble =
        document.getElementById('columnBubble');

    const tbody =
        document.getElementById('columnBubbleBody');

    if (!gridApi || !bubble || !tbody) {
        return;
    }

    tbody.innerHTML = '';

    const allFlatColumns = [

        ...ALL_COLUMNS.filter(col =>
            [
                'serial_no',
                'code',
                'keyword',
                'description',
                'details',
                'is_recursive',
                'is_active'
            ].includes(col.field)
        ),

        ...ALL_COLUMNS.filter(col =>
            ['action'].includes(col.field)
        )
    ];

    allFlatColumns.forEach(col => {

        if (!col.field) return;

        const tr =
            document.createElement('tr');

        const tdCheck =
            document.createElement('td');

        tdCheck.style.width = '40px';

        const checkbox =
            document.createElement('input');

        checkbox.type = 'checkbox';

        checkbox.checked =
            gridApi.getColumn(col.field)?.isVisible() ?? false;

        if (
            [
                'serial_no',
                'code',
                'keyword'
            ].includes(col.field)
        ) {
            checkbox.disabled = true;
        }

        if (col.field === 'action') {
            checkbox.disabled = true;
        }

        checkbox.addEventListener('change', () => {

            gridApi.setColumnsVisible(
                [col.field],
                checkbox.checked
            );

        });

        tdCheck.appendChild(checkbox);

        const tdLabel =
            document.createElement('td');

        tdLabel.textContent =
            col.headerName || col.field;

        tr.append(tdCheck, tdLabel);

        tbody.appendChild(tr);

    });

    bubble.style.display = 'block';
}

document
.getElementById('exportCsv')
.addEventListener('click', () => {

    const visibleColumns =
        gridApi.getAllDisplayedColumns()
            .map(col => col.getColDef())
            .filter(col =>
                col.field &&
                col.field !== 'action'
            );

    const rows = [];

    gridApi.forEachNodeAfterFilterAndSort(node => {

        const row = {};

        visibleColumns.forEach(col => {

            row[col.headerName] =
                node.data[col.field] ?? '';

        });

        rows.push(row);

    });

    const wb =
        XLSX.utils.book_new();

    const ws =
        XLSX.utils.json_to_sheet(rows);

    XLSX.utils.book_append_sheet(
        wb,
        ws,
        "Keyword Master"
    );

    XLSX.writeFile(
        wb,
        `keyword-master-${new Date().toISOString().slice(0,10)}.xlsx`
    );
});
document
.getElementById('exportPdf')
.addEventListener('click', () => {

    const { jsPDF } =
        window.jspdf;

    const doc =
        new jsPDF();

    const visibleColumns =
        gridApi.getAllDisplayedColumns()
            .map(col => col.getColDef())
            .filter(col =>
                col.field &&
                col.field !== 'action'
            );

    const headers =
        visibleColumns.map(col =>
            col.headerName
        );

    const rows = [];

    gridApi.forEachNodeAfterFilterAndSort(node => {

        rows.push(
            visibleColumns.map(col =>
                node.data[col.field] ?? ''
            )
        );

    });

    doc.autoTable({

        head: [headers],

        body: rows,

        styles: {
            fontSize: 8
        },

        headStyles: {
            fillColor: [41, 128, 185]
        }

    });

    doc.save(
        `keyword-master-${new Date().toISOString().slice(0,10)}.pdf`
    );
});
});
</script>

@endpush