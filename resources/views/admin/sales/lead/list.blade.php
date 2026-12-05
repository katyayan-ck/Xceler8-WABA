@extends(backpack_view('blank'))

@section('title', 'Lead Master')

@push('after_scripts')

    <x-ui.ag-grid-script />

    @basset('https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js')

    @basset('https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js')

    @basset('https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.29/jspdf.plugin.autotable.min.js')

    <script>

        const ALL_COLUMNS =
            @json($gridConfig['columns'] ?? []);

        function getCols(fields) {

            return ALL_COLUMNS.filter(

                col => fields.includes(col.field)

            );

        }

        let gridApi;

        const columnDefs = [

            ...getCols([
                'serial_no',
                'lead_no',
                'capture_date',
                'customer_name',
                'mobile',
                'source_name',
                'segment_name',
                'model_name',
                'variant_name',
                'color_name',
                'priority',
                'status'
            ]),

            ...getCols([

                'action'

            ]).map(col => {

                col.pinned = 'right';
                col.minWidth = 100;
                col.maxWidth = 120;

                col.sortable = false;

                col.filter = false;

                col.cellRenderer = params => params.value || '';

                return col;

            })

        ];

        const gridOptions = {

            columnDefs: columnDefs,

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

                htmlRenderer:
                    params => params.value || ''

            },

            onGridReady: params => {

                gridApi = params.api;

                const defaultFields = [

                    'serial_no',

                    'lead_no',

                    'customer_name',

                    'mobile',

                    'source_name',

                    'segment_name',

                    'model_name',

                    'variant_name',

                    'color_name',

                    'priority',

                    'status',

                    'action'

                ];

                const allCols =

                    gridApi
                        .getAllGridColumns()
                        .map(

                            col => col.getColId()

                        );

                gridApi.setColumnsVisible(
                    allCols,
                    false
                );

                gridApi.setColumnsVisible(
                    defaultFields,
                    true
                );

                setTimeout(

                    () => gridApi.autoSizeAllColumns(),

                    300

                );

            }

        };

        function openColumnBubble() {

            const bubble =
                document.getElementById(
                    'columnBubble'
                );

            const tbody =
                document.getElementById(
                    'columnBubbleBody'
                );

            if (!gridApi || !bubble || !tbody)
                return;

            tbody.innerHTML = '';

            const allFlatColumns = [

                ...getCols([

                    'serial_no',

                    'lead_no',

                    'customer_name',

                    'mobile',

                    'source_name',

                    'segment_name',

                    'model_name',

                    'variant_name',

                    'color_name',

                    'priority',

                    'status'

                ]),

                ...getCols([

                    'action'

                ])

            ];

            allFlatColumns.forEach(col => {

                if (!col.field)
                    return;

                const tr =
                    document.createElement('tr');

                const tdCheck =
                    document.createElement('td');

                tdCheck.style.width = '40px';

                tdCheck.className =
                    'text-center';

                const checkbox =
                    document.createElement('input');

                checkbox.type = 'checkbox';

                checkbox.checked =
                    gridApi
                        .getColumn(col.field)
                        ?.isVisible() ?? false;

                if (

                    [

                        'serial_no',

                        'lead_no',

                        'customer_name'

                    ].includes(col.field)

                ) {

                    checkbox.disabled = true;

                }

                if (col.field == 'action') {

                    checkbox.disabled = true;

                }

                checkbox.addEventListener(

                    'change',

                    () => {

                        gridApi.setColumnsVisible(

                            [col.field],

                            checkbox.checked

                        );

                    }

                );

                tdCheck.appendChild(

                    checkbox

                );

                const tdLabel =
                    document.createElement('td');

                tdLabel.innerText =
                    col.headerName || col.field;

                tr.appendChild(tdCheck);

                tr.appendChild(tdLabel);

                tbody.appendChild(tr);

            });

            bubble.style.display = 'block';

        }

        document.addEventListener(

            'DOMContentLoaded',

            () => {

                const gridDiv =
                    document.querySelector('#myGrid');

                agGrid.createGrid(

                    gridDiv,

                    gridOptions

                );

                document
                    .getElementById('quickFilter')
                    .addEventListener(

                        'input',

                        e => {

                            gridApi.setGridOption(

                                'quickFilterText',

                                e.target.value

                            );

                        }

                    );

                document
                    .getElementById('resetAll')
                    .addEventListener(

                        'click',

                        () => {

                            gridApi.setFilterModel(null);

                            document.getElementById(
                                'quickFilter'
                            ).value = '';

                            gridApi.setGridOption(

                                'quickFilterText',

                                ''

                            );

                            gridApi.setSortModel(null);

                        }

                    );

                document
                    .getElementById(
                        'btnCustomiseHeaders'
                    )
                    .addEventListener(

                        'click',

                        e => {

                            e.stopPropagation();

                            openColumnBubble();

                        }

                    );

                document
                    .getElementById(
                        'closeColumnBubble'
                    )
                    .addEventListener(

                        'click',

                        () => {

                            document.getElementById(
                                'columnBubble'
                            ).style.display = 'none';

                        }

                    );

                document
                    .getElementById(
                        'columnBubble'
                    )
                    .addEventListener(

                        'click',

                        e => e.stopPropagation()

                    );

                document.addEventListener(

                    'click',

                    () => {

                        const bubble =
                            document.getElementById(
                                'columnBubble'
                            );

                        if (

                            bubble &&
                            bubble.style.display == 'block'

                        ) {

                            bubble.style.display = 'none';

                        }

                    }

                );

                document
                    .getElementById(
                        'btnAllHeaders'
                    )
                    .addEventListener(

                        'click',

                        () => {

                            const allCols =
                                gridApi
                                    .getAllGridColumns()
                                    .map(

                                        c => c.getColId()

                                    );

                            gridApi.setColumnsVisible(

                                allCols,

                                true

                            );

                            setTimeout(

                                () =>

                                    gridApi.autoSizeAllColumns(),

                                200

                            );

                        }

                    );
                
                document
                    .getElementById(
                        'btnDefaultHeaders'
                    )
                    .addEventListener(

                        'click',

                        () => {

                            const defaultFields = [

                                'serial_no',

                                'lead_no',

                                'customer_name',

                                'mobile',

                                'source_name',

                                'segment_name',

                                'model_name',

                                'variant_name',

                                'color_name',

                                'priority',

                                'status',

                                'action'

                            ];

                            const allCols =

                                gridApi
                                    .getAllGridColumns()
                                    .map(

                                        c => c.getColId()

                                    );

                            gridApi.setColumnsVisible(

                                allCols,

                                false

                            );

                            gridApi.setColumnsVisible(

                                defaultFields,

                                true

                            );

                            setTimeout(

                                () =>

                                    gridApi.autoSizeAllColumns(),

                                200

                            );

                        }

                    );

                

                document
                    .getElementById(
                        'exportCsv'
                    )
                    .addEventListener(

                        'click',

                        () => {

                            const visibleColumns =

                                gridApi
                                    .getAllDisplayedColumns()
                                    .map(

                                        col => col.getColDef()

                                    )
                                    .filter(

                                        col =>

                                            col.field &&
                                            col.field !== 'action'

                                    );

                            const rows = [];

                            gridApi.forEachNodeAfterFilterAndSort(

                                node => {

                                    const row = {};

                                    visibleColumns.forEach(

                                        col => {

                                            row[col.headerName] =

                                                node.data[col.field] ?? '';

                                        }

                                    );

                                    rows.push(row);

                                }

                            );

                            const wb =

                                XLSX.utils.book_new();

                            const ws =

                                XLSX.utils.json_to_sheet(rows);

                            XLSX.utils.book_append_sheet(

                                wb,

                                ws,

                                "Leads"

                            );

                            XLSX.writeFile(

                                wb,

                                `leads-${new Date().toISOString().slice(0, 10)}.xlsx`

                            );

                        }

                    );

                

                document
                    .getElementById(
                        'exportPdf'
                    )
                    .addEventListener(

                        'click',

                        () => {

                            const {

                                jsPDF

                            } = window.jspdf;

                            const doc =

                                new jsPDF();

                            const visibleColumns =

                                gridApi
                                    .getAllDisplayedColumns()
                                    .map(

                                        col => col.getColDef()

                                    )
                                    .filter(

                                        col =>

                                            col.field &&
                                            col.field !== 'action'

                                    );

                            const headers =

                                visibleColumns.map(

                                    col => col.headerName

                                );

                            const rows = [];

                            gridApi.forEachNodeAfterFilterAndSort(

                                node => {

                                    const row = [];

                                    visibleColumns.forEach(

                                        col => {

                                            row.push(

                                                node.data[col.field] ?? ''

                                            );

                                        }

                                    );

                                    rows.push(row);

                                }

                            );

                            doc.autoTable({

                                head: [

                                    headers

                                ],

                                body: rows,

                                styles: {

                                    fontSize: 8

                                },

                                headStyles: {

                                    fillColor: [

                                        41,

                                        128,

                                        185

                                    ]

                                }

                            });

                            doc.save(

                                `leads-${new Date().toISOString().slice(0, 10)}.pdf`

                            );

                        }

                    );

            });

    </script>

@endpush

@section('content')

    <div class="row">

        <div class="col-12">

            <div class="card">

                <!-- HEADER -->

                <div
                    class="card-header bg-gradient-primary d-flex justify-content-between align-items-center flex-nowrap flex-md-nowrap flex-wrap gap-3">

                    <h2 class="card-title mb-0 fw-bold text-body text-nowrap">

                        {{ $title ?? 'Lead Master' }}

                    </h2>

                    <div class="d-flex align-items-center gap-3 flex-nowrap">

                        <a href="{{ backpack_url('sales/lead/create') }}" class="btn btn-blue btn-sm fw-bold shadow-sm">

                            <i class="la la-plus me-1"></i>

                            Add New Lead

                        </a>

                    </div>

                </div>

                <!-- BODY -->

                <div class="card-body p-0 xl-grid-host">

                    <div
                        class="d-flex justify-content-between align-items-center flex-wrap gap-3 p-3 border-bottom bg-surface">

                        <div class="d-flex align-items-center gap-2 flex-nowrap">

                            <input type="text" id="quickFilter" class="form-control" style="width:260px;min-width:260px;"
                                placeholder="Smart Search...">

                            <button id="resetAll" class="btn btn-outline-danger btn-sm">

                                Reset

                            </button>

                        </div>

                        <div class="d-flex gap-2 flex-wrap justify-content-center">

                            <button id="btnDefaultHeaders" class="btn btn-secondary btn-sm">

                                Default Headers

                            </button>

                            <div class="position-relative d-inline-block">

                                <button id="btnCustomiseHeaders" class="btn btn-red btn-sm">

                                    Customise Headers

                                </button>

                                <div id="columnBubble" class="xl-col-bubble">

                                    <div class="d-flex justify-content-between align-items-center px-2 py-1 border-bottom">

                                        <strong style="font-size:13px;">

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

                            <button id="btnAllHeaders" class="btn btn-blue btn-sm">

                                All Headers

                            </button>

                        </div>

                        <div class="d-flex gap-2 flex-wrap">

                            <button id="exportCsv" class="btn btn-sm btn-outline-success">

                                <i class="la la-file-excel" aria-hidden="true"></i><span>Excel</span>

                            </button>

                            <button id="exportPdf" class="btn btn-sm btn-outline-danger">

                                <i class="la la-file-pdf" aria-hidden="true"></i><span>PDF</span>

                            </button>

                        </div>

                    </div>

                    <!-- GRID -->

                    <div id="myGrid" class="ag-theme-quartz xl-grid xl-grid-page">

                    </div>

                </div>

            </div>

        </div>

    </div>

@endsection