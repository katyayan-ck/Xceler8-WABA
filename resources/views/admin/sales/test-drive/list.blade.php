@extends(backpack_view('blank'))

@section('title', $title)

{{-- Sales → Test Drives (DEC-131, restored from the Sales team build): one paginated AG Grid, edit as an icon action. --}}
@section('content')
<div class="row">
    <div class="col-12">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h2 class="card-title mb-0 fw-bold text-body">{{ $title }}</h2>
                @if ($canCreate)
                    <a href="{{ route('sales.test-drive.create') }}" class="btn btn-primary btn-sm fw-bold">
                        <i class="la la-plus me-1" aria-hidden="true"></i> Schedule Test Drive
                    </a>
                @endif
            </div>
            <div class="card-body p-0 xl-grid-host">
                <div class="d-flex align-items-center gap-2 p-3 border-bottom bg-surface">
                    <label for="quickFilter" class="visually-hidden">Search</label>
                    <input type="text" id="quickFilter" class="form-control xl-toolbar-search" placeholder="Smart Search...">
                </div>
                <div id="testDriveGrid" class="ag-theme-quartz xl-grid xl-grid-page"></div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('after_scripts')
<x-ui.ag-grid-script />
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const api = agGrid.createGrid(document.getElementById('testDriveGrid'), {
            rowData: @json($rows),
            columnDefs: [
                { field: 'serial_no', headerName: 'S.No.', pinned: 'left' },
                { field: 'test_drive_no', headerName: 'Test Drive No.', pinned: 'left' },
                { field: 'enquiry_no', headerName: 'Enquiry No.' },
                { field: 'customer_name', headerName: 'Customer Name' },
                { field: 'customer_phone', headerName: 'Phone' },
                { field: 'model', headerName: 'Model' },
                { field: 'variant', headerName: 'Variant' },
                { field: 'stage', headerName: 'Stage' },
                { field: 'sc_code', headerName: 'SC Code' },
                { field: 'scheduled_td_start_time', headerName: 'Scheduled Start' },
                { field: 'actual_td_start_time', headerName: 'Actual Start' },
                { field: 'action', headerName: 'Actions', pinned: 'right', sortable: false, filter: false, cellRenderer: p => p.value || '' },
            ],
            defaultColDef: { sortable: true, filter: true, resizable: true },
            pagination: true,
            paginationPageSize: 50,
            paginationPageSizeSelector: [25, 50, 100],
        });
        document.getElementById('quickFilter').addEventListener('input', e => api.setGridOption('quickFilterText', e.target.value));
    });
</script>
@endpush
