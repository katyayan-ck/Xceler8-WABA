@extends(backpack_view('blank'))

@section('title', $title)

{{--
    WhatsApp Campaign Enquiries (owner 10-10, DEC-128, lite): a plain paginated AG Grid listing of the WhatsApp campaign
    enquiries (current origin WHATSAPP) with the dev/admin columns — no actions, no export. Rows come from
    WhatsappEnquiryService::whatsappList() in server pages of 25 / 50 / 100.
--}}
@section('content')
<div class="container-xl">
    <x-ui.page-header :title="$title" pretitle="Sales · Enquiry" />

    <div class="card">
        <div class="card-header d-flex flex-wrap align-items-center gap-2">
            <h3 class="card-title mb-0">{{ $title }}</h3>
            <span class="badge bg-secondary-lt" id="waCount">0</span>
        </div>
        <div class="card-body p-0 xl-grid-host">
            <div id="waGrid" class="ag-theme-quartz xl-grid xl-grid-page"></div>
        </div>
    </div>
</div>
@endsection

@push('after_scripts')
<x-ui.ag-grid-script />
<script>
(function () {
    const url = @json(route('sales.enquiry.whatsapp-campaign.data'));
    const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const columns = [
        ['enquiry_no', 'Enquiry No.'], ['lead_datetime', 'Lead Date & Time'], ['campaign_name', 'Whatsapp Campaign Name'],
        ['campaign_date', 'Whatsapp Campaign Date'], ['campaign_segment', 'Whatsapp Campaign Segment'], ['campaign_model', 'Whatsapp Campaign Model'],
        ['customer_name', 'Customer Name'], ['customer_mobile', 'Customer Contact No.'], ['model', 'Model'], ['variant', 'Variant'],
        ['pincode', 'Pin Code'], ['vpo', 'VPO'], ['tehsil', 'Tehsil'], ['district', 'District'], ['x8_sc_code', 'X8 Assigned SC'],
        ['x8_sc_mile_id', 'X8 Assigned SC Mile ID'], ['x8_sc_branch', 'X8 Assigned SC Branch'], ['x8_sc_location', 'X8 Assigned SC Location'],
        ['oem_enquiry_no', 'OEM Enquiry No.'],
    ].map(([field, headerName]) => ({ field, headerName, sortable: false }));

    agGrid.createGrid(document.getElementById('waGrid'), {
        columnDefs: columns,
        rowModelType: 'infinite',
        pagination: true,
        paginationPageSize: 50,
        paginationPageSizeSelector: [25, 50, 100],
        cacheBlockSize: 50,
        datasource: {
            getRows(params) {
                fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
                    body: JSON.stringify({ offset: params.startRow, limit: params.endRow - params.startRow }) })
                    .then((r) => r.ok ? r.json() : Promise.reject(r))
                    .then((json) => {
                        document.getElementById('waCount').textContent = Number(json.total).toLocaleString('en-IN');
                        params.successCallback(json.rows, json.total);
                    })
                    .catch(() => params.failCallback());
            },
        },
    });
})();
</script>
@endpush
