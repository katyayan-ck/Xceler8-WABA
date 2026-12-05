{{-- =========================== VIEW OTF BOOKING (READ-ONLY) =========================== --}}

@extends(backpack_view('blank'))

@section('title', 'View OTF Booking')

@push('after_styles')
    <link rel="stylesheet" href="{{ asset('css/pages/admin-sales-enquiry-showOtf.css') }}?v={{ @filemtime(public_path('css/pages/admin-sales-enquiry-showOtf.css')) }}">
@endpush

@section('content')
    <div class="container-fluid pb-5">
        <x-ui.page-header :title="'View OTF Booking : ' . ($otf->otf_no ?? $otf->id)" pretitle="Sales · Enquiries · OTF bookings">
            <a href="{{ url()->previous() }}" class="btn btn-secondary shadow-sm"><i class="la la-arrow-left" aria-hidden="true"></i> Back to List</a>
        </x-ui.page-header>

        <div class="d-flex flex-column">

            {{-- 1. OTF CREDENTIALS --}}
            <div class="card enquiry-card">
                <div class="card-header"><h4 class="mb-0 fw-bold">OTF Credentials</h4></div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-3 mb-3"><label for="f-ro-booking-number" class="form-label">Booking Number</label><input id="f-ro-booking-number" type="text" class="form-control xl-field-muted" value="{{ $otf->id ?? '—' }}" readonly></div>
                        <div class="col-md-3 mb-3"><label for="f-ro-otf-number" class="form-label">OTF Number</label><input id="f-ro-otf-number" type="text" class="form-control xl-field-muted" value="{{ $otf->otf_no ?? '—' }}" readonly></div>
                        <div class="col-md-3 mb-3"><label for="f-ro-so-number" class="form-label">SO Number</label><input id="f-ro-so-number" type="text" class="form-control xl-field-muted" value="{{ $otf->so_no ?? '—' }}" readonly></div>
                        <div class="col-md-3 mb-3"><label for="f-ro-invoice-no" class="form-label">Invoice No.</label><input id="f-ro-invoice-no" type="text" class="form-control xl-field-muted" value="{{ $otf->invoice_no ?? '—' }}" readonly></div>
                        <div class="col-md-3 mb-3"><label for="f-ro-evaluation-id" class="form-label">Evaluation ID</label><input id="f-ro-evaluation-id" type="text" class="form-control xl-field-muted" value="{{ $otf->evaluation_no ?? '—' }}" readonly></div>
                        <div class="col-md-3 mb-3"><label for="f-ro-booking-date" class="form-label">Booking Date</label><input id="f-ro-booking-date" type="text" class="form-control xl-field-muted" value="{{ !empty($otf->booking_date) ? site_date($otf->booking_date) : '—' }}" readonly></div>
                        <div class="col-md-3 mb-3"><label for="f-ro-booking-status" class="form-label">Booking Status</label><input id="f-ro-booking-status" type="text" class="form-control xl-field-muted" value="{{ $otf->status ?? '—' }}" readonly></div>
                        <div class="col-md-3 mb-3"><label for="f-ro-cancellation-date" class="form-label">Cancellation Date</label><input id="f-ro-cancellation-date" type="text" class="form-control xl-field-muted" value="{{ !empty($otf->cancellation_date) ? site_date($otf->cancellation_date) : '—' }}" readonly></div>
                    </div>
                </div>
            </div>

            {{-- 2. CUSTOMER DETAILS --}}
            <div class="card enquiry-card">
                <div class="card-header"><h4 class="mb-0 fw-bold">Customer Details</h4></div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-4 mb-3"><label for="f-ro-customer-name" class="form-label">Customer Name</label><input id="f-ro-customer-name" type="text" class="form-control xl-field-muted" value="{{ $otf->customer_name ?? '—' }}" readonly></div>
                        <div class="col-md-4 mb-3"><label for="f-ro-customer-code" class="form-label">Customer Code</label><input id="f-ro-customer-code" type="text" class="form-control xl-field-muted" value="{{ $otf->customer_code ?? '—' }}" readonly></div>
                        <div class="col-md-4 mb-3"><label for="f-ro-pan-number" class="form-label">PAN Number</label><input id="f-ro-pan-number" type="text" class="form-control xl-field-muted" value="{{ $otf->customer_pan ?? '—' }}" readonly></div>
                        <div class="col-md-4 mb-3"><label for="f-ro-tan-number" class="form-label">TAN Number</label><input id="f-ro-tan-number" type="text" class="form-control xl-field-muted" value="{{ $otf->customer_tan ?? '—' }}" readonly></div>
                        <div class="col-md-4 mb-3"><label for="f-ro-aadhaar-number" class="form-label">Aadhaar Number</label><input id="f-ro-aadhaar-number" type="text" class="form-control xl-field-muted" value="{{ $otf->customer_aadhar ?? '—' }}" readonly></div>
                        
                        <div class="col-md-12 mt-2 mb-3"><hr></div>

                        <div class="col-md-6 mb-3"><label for="f-ro-customer-address" class="form-label">Customer Address</label><input id="f-ro-customer-address" type="text" class="form-control xl-field-muted" value="{{ $otf->customer_address ?? '—' }}" readonly></div>
                        <div class="col-md-2 mb-3"><label for="f-ro-city" class="form-label">City</label><input id="f-ro-city" type="text" class="form-control xl-field-muted" value="{{ $otf->customer_city ?? '—' }}" readonly></div>
                        <div class="col-md-2 mb-3"><label for="f-ro-tehsil" class="form-label">Tehsil</label><input id="f-ro-tehsil" type="text" class="form-control xl-field-muted" value="{{ $otf->customer_tehsil ?? '—' }}" readonly></div>
                        <div class="col-md-2 mb-3"><label for="f-ro-district" class="form-label">District</label><input id="f-ro-district" type="text" class="form-control xl-field-muted" value="{{ $otf->customer_district ?? '—' }}" readonly></div>
                    </div>
                </div>
            </div>

            {{-- 3. VEHICLE DETAILS --}}
            <div class="card enquiry-card">
                <div class="card-header"><h4 class="mb-0 fw-bold">Vehicle Details</h4></div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-3 mb-3"><label for="f-ro-oem-model-code" class="form-label">OEM Model Code</label><input id="f-ro-oem-model-code" type="text" class="form-control xl-field-muted" value="{{ $otf->oem_code ?? '—' }}" readonly></div>
                        <div class="col-md-3 mb-3"><label for="f-ro-segment" class="form-label">Segment</label><input id="f-ro-segment" type="text" class="form-control xl-field-muted" value="{{ $vehicle['segment'] ?? '—' }}" readonly></div>
                        <div class="col-md-3 mb-3"><label for="f-ro-model" class="form-label">Model</label><input id="f-ro-model" type="text" class="form-control xl-field-muted" value="{{ $vehicle['model'] ?? '—' }}" readonly></div>
                        <div class="col-md-3 mb-3"><label for="f-ro-variant" class="form-label">Variant</label><input id="f-ro-variant" type="text" class="form-control xl-field-muted" value="{{ $vehicle['variant'] ?? '—' }}" readonly></div>
                        <div class="col-md-3 mb-3"><label for="f-ro-color" class="form-label">Color</label><input id="f-ro-color" type="text" class="form-control xl-field-muted" value="{{ $vehicle['color'] ?? '—' }}" readonly></div>
                    </div>
                </div>
            </div>

            {{-- 4. SALES CONSULTANT DETAILS --}}
            <div class="card enquiry-card">
                <div class="card-header"><h4 class="mb-0 fw-bold">Sales Consultant Details</h4></div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-3 mb-3"><label for="f-ro-sc-mile-id" class="form-label">SC Mile ID</label><input id="f-ro-sc-mile-id" type="text" class="form-control xl-field-muted" value="{{ $scMileIdStr }}" readonly></div>
                        <div class="col-md-3 mb-3"><label for="f-ro-sc-name" class="form-label">SC Name</label><input id="f-ro-sc-name" type="text" class="form-control xl-field-muted" value="{{ $scDisplay }}" readonly></div>
                        <div class="col-md-3 mb-3"><label for="f-ro-sc-branch" class="form-label">SC Branch</label><input id="f-ro-sc-branch" type="text" class="form-control xl-field-muted" value="{{ $scBranch }}" readonly></div>
                        <div class="col-md-3 mb-3"><label for="f-ro-sc-location" class="form-label">SC Location</label><input id="f-ro-sc-location" type="text" class="form-control xl-field-muted" value="{{ $scLocation }}" readonly></div>
                    </div>
                </div>
            </div>

        </div>
    </div>
@endsection