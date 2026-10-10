@extends(backpack_view('blank'))

@section('title', $title ?? 'All Branches')

@section('content')
<div class="row">
    <div class="col-12">
        <div class="card">
            <!-- HEADER -->
            <div class="card-header bg-gradient-primary d-flex justify-content-between align-items-center flex-nowrap flex-md-nowrap flex-wrap gap-3">
                <h2 class="card-title mb-0 fw-bold text-body text-nowrap">
                    {{ $title ?? 'All Branches' }}
                </h2>
                <div class="d-flex align-items-center gap-3 flex-nowrap">
                </div>
            </div>

            <div class="card-body p-0 xl-grid-host">
                <!-- TOOLBAR -->
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 p-3 border-bottom bg-surface">
                    <div class="d-flex align-items-center gap-2 flex-nowrap">
                        <input type="text" id="quickFilter" class="form-control w-100 w-md-auto xl-toolbar-search" placeholder="Smart Search...">
                        <button id="resetAll" class="btn btn-outline-danger btn-sm text-nowrap">Reset</button>
                    </div>

                    <div class="d-flex gap-2 flex-nowrap justify-content-center">
                        <button id="btnDefaultHeaders" class="btn btn-secondary btn-sm text-nowrap">Default Headers</button>

                        <div class="position-relative d-inline-block">
                            <button id="btnCustomiseHeaders" class="btn btn-red btn-sm text-nowrap">Customise Headers</button>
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

                        <button id="btnAllHeaders" class="btn btn-blue btn-sm text-nowrap">All Headers</button>
                    </div>

                </div>

                <!-- AG Grid -->
                <div id="myGrid" class="ag-theme-quartz xl-grid xl-grid-center-groups xl-grid-page"></div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('after_scripts')
<x-ui.ag-grid-script />

<script>
    const ALL_COLUMNS = @json($gridConfig['columns'] ?? []);

    function getCols(fields) {
        return ALL_COLUMNS.filter(col => fields.includes(col.field));
    }

    let gridApi;

    const columnDefs = [
        ...getCols(['image']).map(col => {
            col.sortable = false;
            col.filter = false;
            col.cellRenderer = 'htmlRenderer';
            return col;
        }),
        ...getCols(['serial_no', 'code', 'branch_code', 'name', 'short_name']).map(col => {
            if (['serial_no', 'code', 'branch_code'].includes(col.field)) {
                col.pinned = 'left';
                col.lockPinned = true;
            }
            if (col.field === 'serial_no') col.width = 60;
            if (col.field === 'code') col.width = 120;
            return col;
        }),
        ...getCols(['description', 'address']),
        ...getCols(['phone', 'email']),
        ...getCols(['city', 'state', 'pincode', 'country']),
        ...getCols(['latitude', 'longitude']),
        ...getCols(['is_head_office', 'is_active'])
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
            cellStyle: { textAlign: 'center' },
            minWidth: 130,   
            wrapText: true,  
            autoHeight: true
        },
        components: {
            htmlRenderer: params => params.value || ''
        },
        onGridReady: params => {
            gridApi = params.api;
            const defaultFields = [
                'serial_no', 'image', 'code', 'branch_code', 'name', 'short_name', 
                'description', 'phone', 'email', 'address', 'city', 'state', 
                'pincode', 'country', 'latitude', 'longitude', 'is_head_office', 
                'is_active'
            ];
            const allCols = [];
            gridApi.getAllGridColumns().forEach(col => allCols.push(col.getColId()));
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
            ...getCols(['serial_no', 'image', 'code', 'name', 'short_name', 'description', 'phone', 'email', 'address', 'city', 'state', 'pincode', 'country', 'latitude', 'longitude', 'is_head_office', 'is_active'])
        ];

        allFlatColumns.forEach(col => {
            if (!col.field) return;

            const tr = document.createElement('tr');
            const tdCheck = document.createElement('td');
            tdCheck.style.width = '40px';

            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            const column = gridApi.getColumn(col.field);
            checkbox.checked = column ? column.isVisible() : false;

            if (['serial_no', 'code','branch_code', 'name', 'short_name'].includes(col.field)) {
                checkbox.checked = true;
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

        document.addEventListener('click', e => {
            const bubble = document.getElementById('columnBubble');
            if (bubble && bubble.style.display === 'block') bubble.style.display = 'none';
        });

        document.getElementById('btnAllHeaders').addEventListener('click', () => {
            const allCols = [];
            gridApi.getAllGridColumns().forEach(col => allCols.push(col.getColId()));
            gridApi.setColumnsVisible(allCols, true);
            setTimeout(() => gridApi.autoSizeAllColumns(), 200);
        });

        document.getElementById('btnDefaultHeaders').addEventListener('click', () => {
            const defaultFields = [
                'serial_no', 'image', 'code', 'branch_code', 'name', 'short_name', 
                'description', 'phone', 'email', 'address', 'city', 'state', 
                'pincode', 'country', 'latitude', 'longitude', 'is_head_office', 
                'is_active'
            ];
            const allCols = [];
            gridApi.getAllGridColumns().forEach(col => allCols.push(col.getColId()));
            gridApi.setColumnsVisible(allCols, false);
            gridApi.setColumnsVisible(defaultFields, true);
            setTimeout(() => gridApi.autoSizeAllColumns(), 200);
        });


    });
</script>
@endpush