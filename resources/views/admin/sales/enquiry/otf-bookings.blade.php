@extends(backpack_view('blank'))

@section('header')
    <section class="container-fluid">
    </section>
@endsection

@section('content')
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div
                    class="card-header bg-gradient-primary
                        d-flex justify-content-between align-items-center
                        flex-nowrap flex-md-nowrap flex-wrap">
                    <h2 class="card-title mb-0 fw-bold text-body text-nowrap">
                        {{ $title ?? 'OTF Bookings' }}
                    </h2>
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

                        <div class="d-flex gap-2 flex-wrap justify-content-center">
                            <button id="btnDefaultHeaders" class="btn btn-secondary btn-sm">
                                Default Headers
                            </button>

                            <div class="position-relative d-inline-block">
                                <button id="btnCustomiseHeaders" class="btn btn-danger btn-sm">
                                    Customise Headers
                                </button>

                                <div id="columnBubble" class="xl-col-bubble">
                                    <div class="d-flex justify-content-between align-items-center px-2 py-1 border-bottom">
                                        <strong class="small">Customise Headers</strong>
                                        <button id="closeColumnBubble"
                                            class="btn btn-sm btn-link text-danger p-0">✕</button>
                                    </div>

                                    <!-- NEW: Search Input for Columns -->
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

                            <button id="btnAllHeaders" class="btn btn-info btn-sm">
                                All Headers
                            </button>
                        </div>

                        <div class="d-flex gap-2 flex-wrap">
                            <button id="exportCsv" class="btn btn-sm btn-outline-success"
                                title="Export CSV">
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
                        <div id="myGrid" class="ag-theme-quartz xl-grid xl-grid-page-lg"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('after_styles')

    <link rel="stylesheet" href="{{ asset('css/pages/admin-sales-enquiry-otf-bookings.css') }}?v={{ @filemtime(public_path('css/pages/admin-sales-enquiry-otf-bookings.css')) }}">
@endpush

@push('after_scripts')
    <x-ui.ag-grid-script />
    @basset('https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js')
    @basset('https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.29/jspdf.plugin.autotable.min.js')

    <script>
        const ALL_COLUMNS = @json($gridConfig['columns'] ?? []);
        const LIST_TYPE = @json($gridConfig['list_type'] ?? 'otf');

        let gridApi;
        let currentSearchText = '';

        const DEFAULT_VISIBLE_FIELDS = [
            'serial_no',
            'booking_no',
            'booking_date',
            'sc_code',
            'booking_status',
            'cancellation_date',
            'segment',
            'model',
            'variant',
            'color',
            'oem_model_code',
            'customer_code',
            'customer_name',
            'customer_address',
            'customer_city',
            'customer_tehsil',
            'customer_district',
            'pan_number',
            'tan_number',
            'aadhaar_number',
            'invoice_no',
            'evaluation_id',
            'so_number',
            'otf_number',
            'action'
        ];

        const columnDefs = ALL_COLUMNS.map(col => {
            if (col.field === 'serial_no' || col.field === 'booking_no') {
                col.pinned = 'left';
            }
            if (col.field === 'action') {
                col.pinned = 'right';
                col.cellRenderer = 'htmlRenderer';
                col.cellClass = 'action-cell';
            }
            return col;
        });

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
                        }, 200);
                    })
                    .catch(err => {
                        // 3. Hide the custom HTML loader on error
                        if (loader) loader.style.display = 'none';
                        console.error('Failed to load OTF bookings', err);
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
            paginationPageSizeSelector: [20, 50, 100, 200],
            cacheBlockSize: 50,
            rowHeight: 30,
            animateRows: true,

            defaultColDef: {
                sortable: true,
                filter: true,
                resizable: true,
                headerClass: 'center-header',
                cellStyle: {
                    textAlign: 'center'
                },
                suppressHeaderMenuButton: false,
            },

            components: {
                htmlRenderer: function(params) {
                    return params.value || '';
                }
            },

            onGridReady: params => {
                gridApi = params.api;

                const allFields = columnDefs.map(col => col.field);

                gridApi.setColumnsVisible(allFields, false);
                gridApi.setColumnsVisible(DEFAULT_VISIBLE_FIELDS, true);

                setTimeout(() => {
                    const visibleIds = gridApi.getAllDisplayedColumns().map(c => c.getColId());
                    gridApi.autoSizeColumns(visibleIds, false);
                }, 400);
            }
        };

        function openColumnBubble() {
            const bubble = document.getElementById('columnBubble');
            const tbody = document.getElementById('columnBubbleBody');

            // NEW: Grab the search input
            const searchInput = document.getElementById('columnSearch');

            if (!gridApi || !bubble || !tbody) return;

            tbody.innerHTML = '';

            // NEW: Clear search value when opening
            if (searchInput) searchInput.value = '';

            const allFields = columnDefs.map(col => col.field).filter(f => f !== 'action');

            const groupTr = document.createElement('tr');
            groupTr.style.background = 'var(--tblr-bg-surface-secondary)';

            const groupCheckTd = document.createElement('td');
            groupCheckTd.style.width = '30px';
            groupCheckTd.className = 'text-center';

            const groupCheckbox = document.createElement('input');
            groupCheckbox.type = 'checkbox';

            const visibleCount = allFields.filter(f => {
                const col = gridApi.getColumn(f);
                return col && col.isVisible();
            }).length;

            groupCheckbox.checked = visibleCount === allFields.length && allFields.length > 0;
            groupCheckbox.indeterminate = visibleCount > 0 && visibleCount < allFields.length;
            groupCheckbox.disabled = true;

            groupCheckTd.appendChild(groupCheckbox);

            const groupLabelTd = document.createElement('td');
            groupLabelTd.colSpan = 2;
            groupLabelTd.innerHTML = `<strong>All Headers</strong>`;

            groupTr.appendChild(groupCheckTd);
            groupTr.appendChild(groupLabelTd);
            tbody.appendChild(groupTr);

            allFields.forEach(field => {
                const colDef = columnDefs.find(c => c.field === field);
                if (!colDef) return;

                const tr = document.createElement('tr');

                const tdCheck = document.createElement('td');
                tdCheck.style.paddingLeft = '40px';
                tdCheck.className = 'text-center';

                const checkbox = document.createElement('input');
                checkbox.type = 'checkbox';

                const col = gridApi.getColumn(field);
                checkbox.checked = col ? col.isVisible() : false;

                checkbox.addEventListener('change', () => {
                    gridApi.setColumnsVisible([field], checkbox.checked);
                });

                tdCheck.appendChild(checkbox);

                const tdLabel = document.createElement('td');
                tdLabel.innerText = colDef.headerName;

                tr.appendChild(tdCheck);
                tr.appendChild(tdLabel);
                tbody.appendChild(tr);
            });

            // NEW: Ensure all generated rows are visible initially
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

        document.getElementById('btnCustomiseHeaders')?.addEventListener('click', e => {
            e.stopPropagation();
            openColumnBubble();
        });

        // NEW: Search filter event listener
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

        document.getElementById('closeColumnBubble')?.addEventListener('click', () => {
            document.getElementById('columnBubble').style.display = 'none';
        });

        document.getElementById('columnBubble')?.addEventListener('click', e => e.stopPropagation());

        document.addEventListener('click', () => {
            const bubble = document.getElementById('columnBubble');
            if (bubble) bubble.style.display = 'none';
        });

        document.getElementById('btnAllHeaders')?.addEventListener('click', () => {
            const allFields = columnDefs.map(col => col.field);
            gridApi.setColumnsVisible(allFields, true);
            setTimeout(() => {
                const visibleIds = gridApi.getAllDisplayedColumns().map(c => c.getColId());
                gridApi.autoSizeColumns(visibleIds, false);
            }, 200);
        });

        document.getElementById('btnDefaultHeaders')?.addEventListener('click', () => {
            const allFields = columnDefs.map(col => col.field);

            gridApi.setColumnsVisible(allFields, false);
            gridApi.setColumnsVisible(DEFAULT_VISIBLE_FIELDS, true);

            setTimeout(() => {
                const visibleIds = gridApi.getAllDisplayedColumns().map(c => c.getColId());
                gridApi.autoSizeColumns(visibleIds, false);
            }, 200);
        });

        document.addEventListener('DOMContentLoaded', () => {
            const gridDiv = document.querySelector('#myGrid');
            gridApi = agGrid.createGrid(gridDiv, gridOptions);

            document.getElementById('quickFilter')?.addEventListener('input', debounce(e => {
                currentSearchText = e.target.value.trim();
                
                // Show the custom HTML loader
                const loader = document.getElementById('gridLoader');
                if (loader) loader.style.display = 'flex';
                
                gridApi.setGridOption('datasource', dataSource);
            }, 400));

            document.getElementById('resetAll')?.addEventListener('click', () => {
                document.getElementById('quickFilter').value = '';
                currentSearchText = '';
                
                // Show the custom HTML loader
                const loader = document.getElementById('gridLoader');
                if (loader) loader.style.display = 'flex';
                
                gridApi.setFilterModel(null);
                gridApi.applyColumnState({
                    defaultState: {
                        sort: null
                    }
                });
                gridApi.setGridOption('datasource', dataSource);
            });

            document.getElementById('exportCsv')?.addEventListener('click', () => {
                const params = new URLSearchParams({
                    searchText: currentSearchText,
                    list_type: LIST_TYPE
                });
                window.location.href = '{{ backpack_url('sales/enquiry/export-legacy') }}?' + params.toString();
            });

            $('#exportPdf').on('click', function() {
                const selectedRows = gridApi ? gridApi.getSelectedRows() : [];

                if (!selectedRows || selectedRows.length === 0) {
                    XL.notify('Please select at least one record to export PDF.');
                    return;
                }

                {{-- 
                    When a dedicated PDF export route is created, un-comment the request below:
                    const selectedIds = selectedRows.map(row => row.id);
                    $.ajax({
                        url: "{{ url('admin/otf-bookings/export-pdf') }}",
                        type: "POST",
                        data: {
                            _token: "{{ csrf_token() }}",
                            ids: selectedIds
                        },
                        xhrFields: {
                            responseType: 'blob'
                        },
                        success: function(blob) {
                            const url = window.URL.createObjectURL(blob);
                            const a = document.createElement('a');
                            a.href = url;
                            a.download = 'otf_bookings_' + new Date().toISOString().slice(0, 10) + '.pdf';
                            document.body.appendChild(a);
                            a.click();
                            a.remove();
                            window.URL.revokeObjectURL(url);
                        },
                        error: function(xhr, status, error) {
                            console.error('PDF Export Error:', error);
                            XL.notify('Failed to generate PDF export. Please try again.');
                        }
                    });
                --}}
            });
        });
    </script>
@endpush
