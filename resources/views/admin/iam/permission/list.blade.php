@extends(backpack_view('blank'))

@section('title', $title ?? 'All Permissions')

@section('content')
<div class="row">
    <div class="col-12">
        <div class="card">
            <!-- HEADER -->
            <div class="card-header bg-gradient-primary d-flex justify-content-between align-items-center flex-nowrap flex-md-nowrap flex-wrap gap-3">
                <h2 class="card-title mb-0 fw-bold text-body text-nowrap">
                    {{ $title ?? 'All Permissions' }}
                </h2>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    {{-- DEC-104: catalogue with module / process / permission descriptions — download, edit, upload --}}
                    <a href="{{ route('iam.permission.catalogue.export') }}" class="btn btn-outline-secondary btn-sm" title="Module, process and permission descriptions as .xlsx">
                        <i class="la la-file-excel me-1"></i> Export catalogue
                    </a>
                    @can('iam.rbac.mg')
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="collapse" data-bs-target="#catalogueImport" aria-expanded="false" aria-controls="catalogueImport">
                            <i class="la la-upload me-1"></i> Import descriptions
                        </button>
                        <a href="{{ backpack_url('iam/permission/create') }}" class="btn btn-blue btn-sm fw-bold shadow-sm">
                            <i class="la la-plus me-1"></i> Add New Permission
                        </a>
                    @endcan
                </div>
            </div>
            @can('iam.rbac.mg')
                <div class="collapse" id="catalogueImport">
                    <form method="POST" action="{{ route('iam.permission.catalogue.import') }}" enctype="multipart/form-data" class="card-body border-bottom">
                        @csrf
                        <p class="text-body-secondary small mb-2">Upload an edited catalogue (.xlsx from <em>Export catalogue</em>). Only the description columns are read; a blank cell keeps the current text.</p>
                        <x-ui.upload name="file" accept=".xlsx" />
                        @error('file')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                        <button type="submit" class="btn btn-primary btn-sm mt-2">Import descriptions</button>
                    </form>
                </div>
            @endcan

            <!-- BODY -->
            <div class="card-body p-0 xl-grid-host">
                <!-- TOOLBAR -->
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 p-3 border-bottom bg-surface">
                    <div class="d-flex align-items-center gap-2 flex-nowrap">
                        <input type="text" id="quickFilter" class="xl-search-260 form-control"  placeholder="Smart Search...">
                        <button id="resetAll" class="btn btn-outline-danger btn-sm">Reset</button>
                    </div>

                    <div class="d-flex gap-2 flex-wrap justify-content-center">
                        <button id="btnDefaultHeaders" class="btn btn-secondary btn-sm">Default Headers</button>

                        <div class="position-relative d-inline-block">
                            <button id="btnCustomiseHeaders" class="btn btn-red btn-sm">Customise Headers</button>
                            <div id="columnBubble" class="xl-col-bubble">
                                <div class="d-flex justify-content-between align-items-center px-2 py-1 border-bottom">
                                    <strong class="small">Customise Headers</strong>
                                    <button id="closeColumnBubble" class="btn btn-sm btn-link text-danger p-0">✕</button>
                                </div>
                                <div class="xl-col-bubble-body">
                                    <table class="table table-sm mb-0">
                                        <tbody id="columnBubbleBody"></tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <button id="btnAllHeaders" class="btn btn-blue btn-sm">All Headers</button>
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

                <!-- AG Grid -->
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

    function getCols(fields) {
        return ALL_COLUMNS.filter(col => fields.includes(col.field));
    }

    let gridApi;
    const defaultFields = ['serial_no', 'module_name', 'process_name', 'name', 'description', 'guard_name', 'action'];

    const columnDefs = [
        ...getCols(['serial_no', 'module_name', 'process_name', 'name', 'description']).map(col => {
            if (col.field === 'serial_no') {
                col.pinned = 'left';
                col.width = 80;
            }
            return col;
        }),
        ...getCols(['guard_name']),
        ...getCols(['action']).map(col => {
            col.pinned = 'right';
            col.width = 140;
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
        paginationPageSizeSelector: [20, 50, 100, 200],
        rowHeight: 28,
        animateRows: true,
        defaultColDef: {
            sortable: true,
            filter: true,
            resizable: true,
            headerClass: 'center-header',
            cellStyle: { textAlign: 'center' }
        },
        components: {
            htmlRenderer: params => params.value || ''
        },
        onGridReady: params => {
            gridApi = params.api;
            const allCols = gridApi.getAllGridColumns().map(col => col.getColId());
            gridApi.setColumnsVisible(allCols, false);
            gridApi.setColumnsVisible(defaultFields, true);
            setTimeout(() => gridApi.autoSizeAllColumns(), 300);
        }
    };

    function openColumnBubble() {
        const bubble = document.getElementById('columnBubble');
        const tbody = document.getElementById('columnBubbleBody');
        if (!gridApi || !bubble || !tbody) return;

        tbody.innerHTML = '';
        const allFlatColumns = [
            ...getCols(['serial_no', 'module_name', 'process_name', 'name', 'guard_name', 'action'])
        ];

        allFlatColumns.forEach(col => {
            if (!col.field) return;

            const tr = document.createElement('tr');
            const tdCheck = document.createElement('td');
            tdCheck.style.width = '40px';
            tdCheck.className = 'text-center';

            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.checked = gridApi.getColumn(col.field)?.isVisible() ?? false;

            if (['serial_no', 'name', 'action'].includes(col.field)) {
                checkbox.disabled = true;
            }

            checkbox.addEventListener('change', () => {
                gridApi.setColumnsVisible([col.field], checkbox.checked);
            });

            tdCheck.appendChild(checkbox);

            const tdLabel = document.createElement('td');
            tdLabel.innerText = col.headerName || col.field;

            tr.appendChild(tdCheck);
            tr.appendChild(tdLabel);
            tbody.appendChild(tr);
        });

        bubble.style.display = 'block';
    }

    document.addEventListener('DOMContentLoaded', () => {
        const gridDiv = document.querySelector('#myGrid');
        agGrid.createGrid(gridDiv, gridOptions);

        document.getElementById('quickFilter').addEventListener('input', e => {
            gridApi.setGridOption('quickFilterText', e.target.value);
        });

        document.getElementById('resetAll').addEventListener('click', () => {
            gridApi.setFilterModel(null);
            document.getElementById('quickFilter').value = '';
            gridApi.setGridOption('quickFilterText', '');
            gridApi.setSortModel(null);
        });

        document.getElementById('btnCustomiseHeaders').addEventListener('click', e => {
            e.stopPropagation();
            openColumnBubble();
        });

        document.getElementById('closeColumnBubble').addEventListener('click', () => {
            document.getElementById('columnBubble').style.display = 'none';
        });

        document.getElementById('columnBubble').addEventListener('click', e => e.stopPropagation());

        document.addEventListener('click', () => {
            const bubble = document.getElementById('columnBubble');
            if (bubble && bubble.style.display === 'block') bubble.style.display = 'none';
        });

        document.getElementById('btnAllHeaders').addEventListener('click', () => {
            const allCols = gridApi.getAllGridColumns().map(c => c.getColId());
            gridApi.setColumnsVisible(allCols, true);
            setTimeout(() => gridApi.autoSizeAllColumns(), 200);
        });

        document.getElementById('btnDefaultHeaders').addEventListener('click', () => {
            const allCols = gridApi.getAllGridColumns().map(c => c.getColId());
            gridApi.setColumnsVisible(allCols, false);
            gridApi.setColumnsVisible(defaultFields, true);
            setTimeout(() => gridApi.autoSizeAllColumns(), 200);
        });

        document.getElementById('exportCsv').addEventListener('click', () => {
            const visibleColumns = gridApi.getAllDisplayedColumns()
                .map(col => col.getColDef())
                .filter(col => col.field && col.field !== 'action');

            const rows = [];
            gridApi.forEachNodeAfterFilterAndSort(node => {
                const row = {};
                visibleColumns.forEach(col => {
                    row[col.headerName] = node.data[col.field] ?? '';
                });
                rows.push(row);
            });

            const wb = XLSX.utils.book_new();
            const ws = XLSX.utils.json_to_sheet(rows);
            XLSX.utils.book_append_sheet(wb, ws, "Permissions");
            XLSX.writeFile(wb, `permissions-${new Date().toISOString().slice(0,10)}.xlsx`);
        });

        document.getElementById('exportPdf').addEventListener('click', () => {
            const { jsPDF } = window.jspdf;
            const doc = new jsPDF();

            const visibleColumns = gridApi.getAllDisplayedColumns()
                .map(col => col.getColDef())
                .filter(col => col.field && col.field !== 'action');

            const headers = visibleColumns.map(col => col.headerName);

            const rows = [];
            gridApi.forEachNodeAfterFilterAndSort(node => {
                const row = [];
                visibleColumns.forEach(col => {
                    row.push(node.data[col.field] ?? '');
                });
                rows.push(row);
            });

            doc.autoTable({
                head: [headers],
                body: rows,
                styles: { fontSize: 8 },
                headStyles: { fillColor: [41, 128, 185] },
            });

            doc.save(`permissions-${new Date().toISOString().slice(0,10)}.pdf`);
        });
    });
</script>
@endpush