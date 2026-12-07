@extends(backpack_view('blank'))

@section('content')
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div
                    class="card-header bg-gradient-primary d-flex justify-content-between align-items-center flex-nowrap flex-md-nowrap flex-wrap gap-3">
                    <h2 class="card-title mb-0 fw-bold text-body text-nowrap">
                        {{ isset($title) ? trim(explode('(', $title)[0]) : 'Enquiry Grid' }}
                    </h2>
                    {{-- DEC-361 (meeting 05-12, to-do 1.130): add an enquiry straight from Xceler8 Fresh Enquiries --}}
                    @if (($listType ?? null) === 'xceler8' && backpack_user()->can('sls.enqr.cr'))
                        <a href="{{ route('sales.enquiry.create') }}" class="btn btn-sm btn-outline-primary text-nowrap"
                           data-xl-tip="Add a new enquiry (DMS number and consultant on the form)"><i class="la la-plus-circle" aria-hidden="true"></i><span>Add enquiry</span></a>
                    @endif
                </div>

                <div class="card-body p-0 xl-grid-host">
                    <div
                        class="d-flex justify-content-between align-items-center flex-wrap gap-3 p-3 border-bottom bg-surface">
                        <div class="d-flex align-items-center gap-2 flex-nowrap">
                            <input type="text" id="quickFilter" class="form-control w-100 w-md-auto xl-toolbar-search" placeholder="Smart Search...">
                            <button id="resetAll" class="btn btn-outline-danger btn-sm text-nowrap">Reset</button>
                        </div>

                        <div class="d-flex gap-2 flex-nowrap justify-content-center">
                            <button id="btnDefaultHeaders" class="btn btn-secondary btn-sm text-nowrap">Default
                                Headers</button>
                            <div class="position-relative d-inline-block">
                                <button id="btnCustomiseHeaders" class="btn btn-red btn-sm text-nowrap">Customise
                                    Headers</button>
                                <div id="columnBubble" class="xl-col-bubble">
                                    <div class="d-flex justify-content-between align-items-center px-2 py-1 border-bottom">
                                        <strong class="small">Customise Headers</strong>
                                        <button id="closeColumnBubble"
                                            class="btn btn-sm btn-link text-danger p-0">✕</button>
                                    </div>

                                    <div class="p-2 border-bottom">
                                        <input type="text" id="columnSearch" class="form-control form-control-sm"
                                            placeholder="Search headers...">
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

                        <div class="d-flex gap-2 flex-nowrap">
                            <button id="exportCsv" class="btn btn-sm btn-outline-success"
                                title="Export Excel">
                                <i class="la la-file-excel" aria-hidden="true"></i><span>Excel</span>
                            </button>
                            <button id="exportPdf" class="btn btn-sm btn-outline-danger"
                                title="Export PDF">
                                <i class="la la-file-pdf" aria-hidden="true"></i><span>PDF</span>
                            </button>
                        </div>
                    </div>

                    <!-- GRID CONTAINER WITH LOADER WRAPPER -->
<div class="xl-grid-wrap">
    <div id="gridLoader" class="xl-grid-loader" style="display:none;">
        <div class="spinner-border text-primary" role="status">
            <span class="visually-hidden">Loading...</span>
        </div>
    </div>
    <div id="myGrid" class="ag-theme-quartz xl-grid xl-grid-page"></div>
</div>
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
        const DEFAULT_FIELDS = @json($gridConfig['defaultColumns'] ?? []);
        const LIST_TYPE = @json($gridConfig['list_type'] ?? 'assigned_quick');

        let gridApi;
        let currentSearchText = '';

        const columnDefs = [
            ...ALL_COLUMNS.filter(col => col.field !== 'action'),
            ...ALL_COLUMNS.filter(col => col.field === 'action').map(col => {
                col.pinned = 'right';
                col.width = LIST_TYPE === 'xceler8' ? 175 : 140;   // DEC-361: room for the Call button
                col.sortable = false;
                col.filter = false;
                col.cellRenderer = 'htmlRenderer';
                return col;
            })
        ];

        function getValidDefaultColumns() {
            if (!gridApi) return [];
            const allColsInGrid = gridApi.getAllGridColumns().map(c => c.getColId());
            return DEFAULT_FIELDS.filter(field => allColsInGrid.includes(field));
        }

        const dataSource = {
            getRows: function(params) {
                // 1. Show the custom HTML loader
                const loader = document.getElementById('gridLoader');
                if (loader) loader.style.display = 'flex';

                fetch('{{ backpack_url('sales/enquiry/grid-data') }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        },
                        body: JSON.stringify({
                            startRow: params.startRow,
                            endRow: params.endRow,
                            sortModel: params.sortModel,
                            filterModel: params.filterModel,
                            searchText: currentSearchText,
                            list_type: LIST_TYPE
                        })
                    })
                    .then(res => res.json())
                    .then(data => {
                        // 2. Hide the custom HTML loader
                        if (loader) loader.style.display = 'none';

                        params.successCallback(data.rows || [], data.lastRow ?? 0);

                        setTimeout(() => {
                            if (gridApi) {
                                gridApi.autoSizeColumns(['action']);
                            }
                        }, 100);
                    })
                    .catch(err => {
                        // 3. Hide the custom HTML loader on error
                        if (loader) loader.style.display = 'none';
                        console.error('Failed to load enquiries', err);
                        params.failCallback();
                    });
            }
        };

        const gridOptions = {
            columnDefs: columnDefs,
            rowModelType: 'infinite',
            datasource: dataSource,
            pagination: true,
            paginationPageSize: 50,
            cacheBlockSize: 50,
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
                htmlRenderer: params => params.value || ''
            },
            onGridReady: params => {
                gridApi = params.api;
                const allCols = gridApi.getAllGridColumns().map(col => col.getColId());
                gridApi.setColumnsVisible(allCols, false);

                const validDefaults = getValidDefaultColumns();
                gridApi.setColumnsVisible(validDefaults.length ? validDefaults : allCols, true);

                setTimeout(() => gridApi.autoSizeAllColumns(), 300);
            }
        };

        function openColumnBubble() {
            const bubble = document.getElementById('columnBubble');
            const tbody = document.getElementById('columnBubbleBody');
            const searchInput = document.getElementById('columnSearch');

            if (!gridApi || !bubble || !tbody) return;

            tbody.innerHTML = '';
            if (searchInput) searchInput.value = '';

            ALL_COLUMNS.forEach(col => {
                if (!col.field) return;

                const tr = document.createElement('tr');
                const tdCheck = document.createElement('td');
                tdCheck.style.width = '40px';

                const checkbox = document.createElement('input');
                checkbox.type = 'checkbox';
                checkbox.checked = gridApi.getColumn(col.field)?.isVisible() ?? false;

                if (['serial_no', 'x8_enquiry_no', 'action'].includes(col.field)) {
                    checkbox.disabled = true;
                }

                checkbox.addEventListener('change', () => {
                    gridApi.setColumnsVisible([col.field], checkbox.checked);
                });

                tdCheck.appendChild(checkbox);

                const tdLabel = document.createElement('td');
                tdLabel.textContent = col.headerName || col.field;

                tr.append(tdCheck, tdLabel);
                tbody.appendChild(tr);
            });

            document.querySelectorAll('#columnBubbleBody tr').forEach(row => row.style.display = '');
            bubble.style.display = 'block';
        }

        function debounce(fn, delay) {
            let timer;
            return (...args) => {
                clearTimeout(timer);
                timer = setTimeout(() => fn(...args), delay);
            };
        }

        document.addEventListener('DOMContentLoaded', () => {
            const gridDiv = document.querySelector('#myGrid');
            agGrid.createGrid(gridDiv, gridOptions);

            document.getElementById('quickFilter').addEventListener('input', debounce(e => {
                currentSearchText = e.target.value.trim();

                // Show the custom HTML loader
                const loader = document.getElementById('gridLoader');
                if (loader) loader.style.display = 'flex';

                if (gridApi) {
                    gridApi.setGridOption('datasource', {
                        ...dataSource
                    });
                }
            }, 400));

            document.getElementById('resetAll').addEventListener('click', () => {
                document.getElementById('quickFilter').value = '';
                currentSearchText = '';

                // Show the custom HTML loader
                const loader = document.getElementById('gridLoader');
                if (loader) loader.style.display = 'flex';

                if (gridApi) {
                    gridApi.setFilterModel(null);
                    gridApi.applyColumnState({
                        defaultState: {
                            sort: null
                        }
                    });
                    gridApi.setGridOption('datasource', {
                        ...dataSource
                    });
                }
            });

            document.getElementById('btnCustomiseHeaders').addEventListener('click', e => {
                e.stopPropagation();
                openColumnBubble();
            });

            document.getElementById('columnSearch')?.addEventListener('input', function(e) {
                const searchTerm = e.target.value.toLowerCase();
                const rows = document.querySelectorAll('#columnBubbleBody tr');

                rows.forEach(row => {
                    const labelTd = row.querySelector('td:nth-child(2)');
                    if (labelTd) {
                        const text = labelTd.textContent.toLowerCase();
                        row.style.display = text.includes(searchTerm) ? '' : 'none';
                    }
                });
            });

            document.getElementById('closeColumnBubble').addEventListener('click', () => {
                document.getElementById('columnBubble').style.display = 'none';
            });

            document.getElementById('columnBubble').addEventListener('click', e => e.stopPropagation());

            document.addEventListener('click', () => {
                const bubble = document.getElementById('columnBubble');
                if (bubble?.style.display === 'block') bubble.style.display = 'none';
            });

            document.getElementById('btnAllHeaders').addEventListener('click', () => {
                const allCols = gridApi.getAllGridColumns().map(c => c.getColId());
                gridApi.setColumnsVisible(allCols, true);
                setTimeout(() => gridApi.autoSizeAllColumns(), 200);
            });

            document.getElementById('btnDefaultHeaders').addEventListener('click', () => {
                const allCols = gridApi.getAllGridColumns().map(c => c.getColId());
                gridApi.setColumnsVisible(allCols, false);

                const validDefaults = getValidDefaultColumns();
                gridApi.setColumnsVisible(validDefaults, true);

                setTimeout(() => gridApi.autoSizeAllColumns(), 200);
            });

            document.getElementById('exportCsv').addEventListener('click', () => {
                const params = new URLSearchParams({
                    searchText: currentSearchText,
                    list_type: LIST_TYPE
                });
                window.location.href = '{{ backpack_url('sales/enquiry/export-legacy') }}?' + params.toString();
            });

            document.getElementById('exportPdf').addEventListener('click', () => {
                const {
                    jsPDF
                } = window.jspdf;
                const doc = new jsPDF();

                const visibleColumns = gridApi.getAllDisplayedColumns()
                    .map(col => col.getColDef())
                    .filter(col => col.field && col.field !== 'action');

                const headers = visibleColumns.map(col => col.headerName);
                const rows = [];

                gridApi.forEachNodeAfterFilterAndSort(node => {
                    if (!node.data) return;
                    rows.push(visibleColumns.map(col => node.data[col.field] ?? ''));
                });

                doc.autoTable({
                    head: [headers],
                    body: rows,
                    styles: {
                        fontSize: 8
                    },
                    headStyles: {
                        fillColor: [41, 128, 185]
                    },
                });

                doc.save(`${LIST_TYPE}-enquiries-${new Date().toISOString().slice(0, 10)}.pdf`);
            });
        });
    </script>
@endpush
