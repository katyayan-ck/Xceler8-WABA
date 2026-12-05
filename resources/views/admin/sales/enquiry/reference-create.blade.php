@extends(backpack_view('blank'))

@section('title', 'Add Reference Enquiry')

@section('content')
    <div class="container-fluid">
        <x-ui.page-header title="Add Reference Enquiry" pretitle="Sales · Reference enquiries" :pretitle-url="route('sales.enquiry.reference')" />
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header"><h3 class="card-title">Details</h3></div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('sales.enquiry.reference.store') }}" enctype="multipart/form-data">
                            @csrf

                            {{-- =========================== REQUESTED VISIBLE FIELDS =========================== --}}

                            <!-- Referee Details -->
                            <h3 class="mb-0 ms-3" style="color: var(--tblr-body-color) !important;">Referee Details</h3>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-4 mb-3">
                                        <label for="referred_by" class="form-label">Referee Type <span class="text-danger">*</span></label>
                                        <select name="referred_by" id="referred_by" class="form-control form-select"
                                            required>
                                            <option value="">Select Referee Type</option>
                                            <option value="Customer">Customer</option>
                                            <option value="Team Member">Team Member</option>
                                            <option value="Promoter">Promoter</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label for="referee_phone" class="form-label">Referee Contact No. <span
                                                class="text-danger">*</span></label>
                                        <!-- Changed to text, strictly restricted to 10 numbers -->
                                        <input type="text" name="referee_phone" id="referee_phone" class="form-control"
                                            maxlength="10"
                                            oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 10);" required>
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label for="referee_name" class="form-label">Referee Name <span class="text-danger">*</span></label>
                                        <input type="text" name="referee_name" id="referee_name" class="form-control"
                                            required>
                                    </div>
                                </div>
                            </div>

                            <!-- Customer Details -->
                            <h3 class="mb-0 ms-3" style="color: var(--tblr-body-color) !important;">Customer Information</h3>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="f-name" class="form-label">Customer Name <span class="text-danger">*</span></label>
                                        <input id="f-name" type="text" name="name" class="form-control" required>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label for="mobile" class="form-label">Customer Contact No. <span class="text-danger">*</span></label>
                                        <input type="text" id="mobile" name="mobile" class="form-control"
                                            maxlength="10"
                                            oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 10);" required>
                                    </div>
                                </div>
                            </div>

                            <!-- Vehicle Details -->
                            <h3 class="mb-0 ms-3" style="color: var(--tblr-body-color) !important;">Vehicle Details</h3>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-3 mb-3">
                                        <label for="segment_code" class="form-label">Segment <span class="text-danger">*</span></label>
                                        <select name="segment_code" id="segment_code" class="form-control form-select" required>
                                            <option value="">Select Segment</option>
                                            @foreach ($segments as $code => $name)
                                                <option value="{{ $code }}">{{ $name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-3 mb-3">
                                        <label for="model_code" class="form-label">Model <span class="text-danger">*</span></label>
                                        <select name="model_code" id="model_code" class="form-control form-select" required disabled>
                                            <option value="">Select Model</option>
                                        </select>
                                    </div>
                                    <div class="col-md-3 mb-3">
                                        <label for="variant_code" class="form-label">Variant <small class="text-muted"></small></label>
                                        <select name="variant_code" id="variant_code" class="form-control form-select" disabled>
                                            <option value="">Select Variant</option>
                                        </select>
                                    </div>
                                    <div class="col-md-3 mb-3">
                                        <label for="color_code" class="form-label">Color <small class="text-muted"></small></label>
                                        <select name="color_code" id="color_code" class="form-control form-select" disabled>
                                            <option value="">Select Color</option>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <div class="d-flex justify-content-start flex-wrap px-4 mt-2 mb-2">
                                <button type="submit" class="btn btn-success btn-lg">
                                    <i class="la la-save"></i> Save Reference Enquiry
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('after_scripts')
    <script>
        $(function() {
            // Segment -> Model Logic
            $('#segment_code').on('change', function() {
                let segmentCode = $(this).val();
                $('#model_code, #variant_code, #color_code').html('<option value="">Select Option</option>').prop('disabled', true);

                if (segmentCode) {
                    $.get("{{ backpack_url('sales/enquiry/models') }}/" + segmentCode, function(response) {
                        let html = '<option value="">Select Model</option>';
                        $.each(response, function(code, value) {
                            html += `<option value="${code}">${value}</option>`;
                        });
                        $('#model_code').html(html).prop('disabled', false);
                    });
                }
            });

            // Model -> Variant Logic
            $('#model_code').on('change', function() {
                let modelCode = $(this).val();
                $('#variant_code, #color_code').html('<option value="">Select Option</option>').prop('disabled', true);

                if (modelCode) {
                    $.get("{{ backpack_url('sales/enquiry/variants') }}/" + modelCode, function(response) {
                        let html = '<option value="">Select Variant</option>';
                        $.each(response, function(code, item) {
                            html += `<option value="${code}">${item.name}</option>`;
                        });
                        $('#variant_code').html(html).prop('disabled', false);
                    });
                }
            });

            // Variant -> Color Logic
            $('#variant_code').on('change', function() {
                let variantCode = $(this).val();
                $('#color_code').html('<option value="">Select Option</option>').prop('disabled', true);

                if (variantCode) {
                    $.get("{{ backpack_url('sales/enquiry/colors') }}/" + variantCode, function(response) {
                        let html = '<option value="">Select Color</option>';
                        $.each(response, function(code, item) {
                            let val = typeof item === 'object' ? item.name : item;
                            html += `<option value="${code}">${val}</option>`;
                        });
                        $('#color_code').html(html).prop('disabled', false);
                    });
                }
            });
        });
    </script>
@endpush
