@extends(backpack_view('blank'))

@section('title', $title)

{{--
    Sales → Enquiry list screens of the WABA edition (owner 16-11): WhatsApp Campaign Enquiries, Unassigned Quick
    Enquiries, Unassigned Long Enquiries. The main app's toolbar, headers and grid on demo rows
    (DemoEnquiryListService; resources/demo/enquiries.json). Integration points for the WhatsApp module:
      - every row's Send icon fires  window 'waba:send'  with event.detail = {key, name, mobile, segment, list};
        the page only shows a notice until a listener calls event.preventDefault();
      - pushed enquiries (WhatsappEnquiryService::createCampaignEnquiry()) appear on top of the WhatsApp list.
--}}
@section('content')
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-3">
                    <h2 class="card-title mb-0 fw-bold text-body text-nowrap">{{ $title }}</h2>
                    <span class="badge bg-azure-lt" title="Rows are fictional; see docs/demo-enquiry-screens.md">Demo data</span>
                </div>

                <div class="card-body p-0 xl-grid-host">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 p-3 border-bottom bg-surface">
                        <div class="d-flex align-items-center gap-2 flex-nowrap">
                            <label for="quickFilter" class="visually-hidden">Smart Search</label>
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
                                        <button id="closeColumnBubble" class="btn btn-sm btn-link text-danger p-0" aria-label="Close">✕</button>
                                    </div>
                                    <div class="p-2 border-bottom">
                                        <label for="columnSearch" class="visually-hidden">Search headers</label>
                                        <input type="text" id="columnSearch" class="form-control form-control-sm" placeholder="Search headers...">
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
                            <button id="exportCsv" class="btn btn-sm text-nowrap d-flex align-items-center gap-2" title="Export Excel">
                                <img src="{{ asset('images/export-excel.png') }}" alt="Excel" class="xl-export-icon">
                            </button>
                            <button id="exportPdf" class="btn btn-sm text-nowrap d-flex align-items-center gap-2" title="Export PDF">
                                <img src="{{ asset('images/export-pdf.png') }}" alt="PDF" class="xl-export-icon">
                            </button>
                        </div>
                    </div>

                    <div class="xl-grid-wrap">
                        <div id="gridLoader" class="xl-grid-loader d-none">
                            <div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading...</span></div>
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
        const ALL_COLUMNS = @json($gridConfig['columns']);
        const DEFAULT_FIELDS = @json($gridConfig['defaultColumns']);
        const LIST_TYPE = @json($gridConfig['list_type']);
        const DATA_URL = @json(route('sales.enquiry.grid-data'));
        const CSRF = document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}';
        const LOCKED = ['serial_no', 'x8_enquiry_no', 'action'];

        let gridApi;
        let currentSearchText = '';

        function loader(on) {
            const el = document.getElementById('gridLoader');
            if (!el) return;
            el.classList.toggle('d-none', !on);
            el.classList.toggle('d-flex', on);
        }

        const columnDefs = [
            ...ALL_COLUMNS.filter(col => col.field !== 'action'),
            ...ALL_COLUMNS.filter(col => col.field === 'action').map(col => ({
                ...col, pinned: 'right', width: 220, sortable: false, filter: false, cellRenderer: 'htmlRenderer',
            })),
        ];

        function fetchRows(body) {
            return fetch(DATA_URL, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
                body: JSON.stringify({ list_type: LIST_TYPE, searchText: currentSearchText, ...body }),
            }).then(res => res.ok ? res.json() : Promise.reject(res));
        }

        const dataSource = {
            getRows(params) {
                loader(true);
                fetchRows({ startRow: params.startRow, endRow: params.endRow, sortModel: params.sortModel, filterModel: params.filterModel })
                    .then(data => {
                        loader(false);
                        params.successCallback(data.rows || [], data.lastRow ?? 0);
                        setTimeout(() => gridApi && gridApi.autoSizeColumns(['action']), 100);
                    })
                    .catch(() => {
                        loader(false);
                        XL.notify('Failed to load enquiries', 'error');
                        params.failCallback();
                    });
            },
        };

        function getValidDefaultColumns() {
            const inGrid = gridApi.getAllGridColumns().map(c => c.getColId());
            return DEFAULT_FIELDS.filter(f => inGrid.includes(f));
        }

        function showDefaultColumns() {
            const allCols = gridApi.getAllGridColumns().map(c => c.getColId());
            gridApi.setColumnsVisible(allCols, false);
            const defaults = getValidDefaultColumns();
            gridApi.setColumnsVisible(defaults.length ? defaults : allCols, true);
            setTimeout(() => gridApi.autoSizeAllColumns(), 200);
        }

        const gridOptions = {
            columnDefs,
            rowModelType: 'infinite',
            datasource: dataSource,
            pagination: true,
            paginationPageSize: 50,
            cacheBlockSize: 50,
            rowHeight: 28,
            animateRows: true,
            defaultColDef: { sortable: true, filter: true, resizable: true, headerClass: 'center-header', cellStyle: { textAlign: 'center' } },
            components: { htmlRenderer: params => params.value || '' },
            onGridReady: params => {
                gridApi = params.api;
                showDefaultColumns();
            },
        };

        function openColumnBubble() {
            const bubble = document.getElementById('columnBubble');
            const tbody = document.getElementById('columnBubbleBody');
            const search = document.getElementById('columnSearch');
            if (!gridApi || !bubble || !tbody) return;

            tbody.innerHTML = '';
            if (search) search.value = '';
            ALL_COLUMNS.forEach(col => {
                if (!col.field) return;
                const tr = document.createElement('tr');
                const tdCheck = document.createElement('td');
                tdCheck.className = 'w-1';
                const checkbox = document.createElement('input');
                checkbox.type = 'checkbox';
                checkbox.className = 'form-check-input';
                checkbox.id = 'col-' + col.field;
                checkbox.checked = gridApi.getColumn(col.field)?.isVisible() ?? false;
                checkbox.disabled = LOCKED.includes(col.field);
                checkbox.addEventListener('change', () => gridApi.setColumnsVisible([col.field], checkbox.checked));
                tdCheck.appendChild(checkbox);
                const tdLabel = document.createElement('td');
                const label = document.createElement('label');
                label.htmlFor = checkbox.id;
                label.textContent = col.headerName || col.field;
                tdLabel.appendChild(label);
                tr.append(tdCheck, tdLabel);
                tbody.appendChild(tr);
            });
            bubble.style.display = 'block';
        }

        function debounce(fn, delay) {
            let timer;
            return (...args) => { clearTimeout(timer); timer = setTimeout(() => fn(...args), delay); };
        }

        function visibleDataColumns() {
            return gridApi.getAllDisplayedColumns().map(c => c.getColDef()).filter(c => c.field && c.field !== 'action');
        }

        document.addEventListener('DOMContentLoaded', () => {
            agGrid.createGrid(document.querySelector('#myGrid'), gridOptions);

            document.getElementById('quickFilter').addEventListener('input', debounce(e => {
                currentSearchText = e.target.value.trim();
                gridApi && gridApi.setGridOption('datasource', { ...dataSource });
            }, 400));

            document.getElementById('resetAll').addEventListener('click', () => {
                document.getElementById('quickFilter').value = '';
                currentSearchText = '';
                if (!gridApi) return;
                gridApi.setFilterModel(null);
                gridApi.applyColumnState({ defaultState: { sort: null } });
                gridApi.setGridOption('datasource', { ...dataSource });
            });

            document.getElementById('btnCustomiseHeaders').addEventListener('click', e => { e.stopPropagation(); openColumnBubble(); });
            document.getElementById('columnSearch').addEventListener('input', e => {
                const term = e.target.value.toLowerCase();
                document.querySelectorAll('#columnBubbleBody tr').forEach(row => {
                    row.classList.toggle('d-none', !row.textContent.toLowerCase().includes(term));
                });
            });
            document.getElementById('closeColumnBubble').addEventListener('click', () => { document.getElementById('columnBubble').style.display = 'none'; });
            document.getElementById('columnBubble').addEventListener('click', e => e.stopPropagation());
            document.addEventListener('click', () => {
                const bubble = document.getElementById('columnBubble');
                if (bubble?.style.display === 'block') bubble.style.display = 'none';
            });

            document.getElementById('btnAllHeaders').addEventListener('click', () => {
                gridApi.setColumnsVisible(gridApi.getAllGridColumns().map(c => c.getColId()), true);
                setTimeout(() => gridApi.autoSizeAllColumns(), 200);
            });
            document.getElementById('btnDefaultHeaders').addEventListener('click', showDefaultColumns);

            // Excel: every row matching the search / filters / sort, in the visible columns
            document.getElementById('exportCsv').addEventListener('click', () => {
                const cols = visibleDataColumns();
                fetchRows({ sortModel: gridApi.getColumnState().filter(c => c.sort).map(c => ({ colId: c.colId, sort: c.sort })), filterModel: gridApi.getFilterModel() })
                    .then(data => {
                        const sheet = [cols.map(c => c.headerName), ...(data.rows || []).map(r => cols.map(c => r[c.field] ?? ''))];
                        const wb = XLSX.utils.book_new();
                        XLSX.utils.book_append_sheet(wb, XLSX.utils.aoa_to_sheet(sheet), 'Enquiries');
                        XLSX.writeFile(wb, `${LIST_TYPE}-enquiries-${new Date().toISOString().slice(0, 10)}.xlsx`);
                    })
                    .catch(() => XL.notify('Export failed', 'error'));
            });

            // PDF: the rows already loaded in the grid
            document.getElementById('exportPdf').addEventListener('click', () => {
                const { jsPDF } = window.jspdf;
                const doc = new jsPDF({ orientation: 'landscape' });
                const cols = visibleDataColumns();
                const rows = [];
                gridApi.forEachNodeAfterFilterAndSort(node => node.data && rows.push(cols.map(c => node.data[c.field] ?? '')));
                doc.autoTable({ head: [cols.map(c => c.headerName)], body: rows, styles: { fontSize: 7 }, headStyles: { fillColor: [41, 128, 185] } });
                doc.save(`${LIST_TYPE}-enquiries-${new Date().toISOString().slice(0, 10)}.pdf`);
            });

            // Row actions: Send = the WhatsApp integration point; Edit / Quotation / Book are shown for the flow only
            document.getElementById('myGrid').addEventListener('click', e => {
                const send = e.target.closest('.js-waba-send');
                if (send) {
                    const detail = { key: send.dataset.key, name: send.dataset.name, mobile: send.dataset.mobile, segment: send.dataset.segment, list: send.dataset.list };
                    const handled = !window.dispatchEvent(new CustomEvent('waba:send', { detail, cancelable: true }));
                    if (!handled) XL.notify(`WhatsApp integration point: "waba:send" for ${detail.name || detail.key} (${detail.mobile}). No listener is connected yet.`, 'info');
                    return;
                }
                if (e.target.closest('.js-demo-only')) {
                    XL.notify('Not part of the WABA edition: this opens the full enquiry screens in the main app.', 'info');
                }
            });
        });
    </script>
@endpush
