@extends(backpack_view('blank'))

@section('title', 'Edit Lead')

@section('content')

    <div class="container-fluid">
        <x-ui.page-header title="Edit Lead" pretitle="Sales · Leads" :pretitle-url="route('sales.lead.index')" />

        <div class="row">

            <div class="col-12">

                <div class="card">

                    <div class="card-header"><h3 class="card-title">Details</h3></div>

                    <div class="card-body">

                        <form method="POST" action="{{ backpack_url('sales/lead/' . $lead->id) }}">
                            @csrf
                            @method('PUT')


                            @if ($errors->any())
                                <div class="alert alert-danger">
                                    <ul class="mb-0">
                                        @foreach ($errors->all() as $error)
                                            <li>{{ $error }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif

                            <div class="row">

                                <div class="col-md-3 mb-3">

                                    <label for="f-first_name">

                                        First Name

                                         

                                    </label>

                                    <input id="f-first_name" type="text" name="first_name" class="form-control"
                                        value="{{ old('first_name', $lead->first_name) }}" required>

                                </div>

                                <div class="col-md-3 mb-3">

                                    <label for="f-last_name">

                                        Last Name

                                    </label>

                                    <input id="f-last_name" type="text" name="last_name" class="form-control"
                                        value="{{ old('last_name', $lead->last_name) }}">

                                </div>

                                <div class="col-md-3 mb-3">

                                    <label for="f-email">

                                        Email

                                    </label>

                                    <input id="f-email" type="email" name="email" class="form-control"
                                        value="{{ old('email', $lead->email) }}">

                                </div>

                                <div class="col-md-3 mb-3">

                                    <label for="f-mobile">

                                        Contact No.

                                         

                                    </label>

                                    <input id="f-mobile" type="text" name="mobile" maxlength="10" class="form-control"
                                        value="{{ old('mobile', $lead->mobile) }}" required>

                                </div>

                                <div class="col-md-3 mb-3">

                                    <label for="f-occupation">

                                        Occupation

                                    </label>

                                    <input id="f-occupation" type="text" name="occupation" class="form-control"
                                        value="{{ old('occupation', $lead->occupation) }}">

                                </div>

                                <div class="col-md-3 mb-3">

                                    <label for="segment_code">
                                        Segment
                                         
                                    </label>

                                    <select name="segment_code" id="segment_code" class="form-control form-select" required>

                                        <option value="">Select Segment</option>

                                        @foreach($segments as $code => $name)

                                            <option value="{{ $code }}" {{ old('segment_code', $lead->segment_code) == $code ? 'selected' : '' }}>

                                                {{ $name }}

                                            </option>

                                        @endforeach

                                    </select>

                                </div>

                                <div class="col-md-3 mb-3">

                                    <label for="model_code">

                                        Model

                                         

                                    </label>

                                    <select name="model_code" id="model_code" class="form-control form-select" required>

                                        <option value="">Select Model</option>

                                        @foreach($models as $code => $name)

                                            <option value="{{ $code }}" {{ old('model_code', $lead->model_code) == $code ? 'selected' : '' }}>

                                                {{ $name }}

                                            </option>

                                        @endforeach

                                    </select>

                                </div>

                                <div class="col-md-4 mb-3">

                                    <label for="variant_code">

                                        Variant

                                         

                                    </label>

                                    <select name="variant_code" id="variant_code" class="form-control form-select" required>

                                        <option value="">Select Variant</option>

                                        @foreach($variants as $code => $name)

                                            <option value="{{ $code }}" {{ variant_key(old('variant_code', $lead->variant_code)) == $code ? 'selected' : '' }}>

                                                {{ $name }}

                                            </option>

                                        @endforeach

                                    </select>

                                </div>

                                <div class="col-md-4 mb-3">

                                    <label for="color_code">

                                        Color

                                         

                                    </label>

                                    <select name="color_code" id="color_code" class="form-control form-select" required>

                                        <option value="">Select Color</option>

                                        @foreach($colors as $code => $name)

                                            <option value="{{ $code }}" {{ old('color_code', $lead->color_code) == $code ? 'selected' : '' }}>

                                                {{ $name }}

                                            </option>

                                        @endforeach

                                    </select>

                                </div>

                                <div class="col-md-3 mb-3">

                                    <label for="f-source_code">

                                        Lead Source

                                         

                                    </label>

                                    <select id="f-source_code" name="source_code" class="form-control form-select" required>

                                        <option value="">
                                            Select Lead Source
                                        </option>

                                        @foreach($sources as $code => $name)

                                            <option value="{{ $code }}" {{ old('source_code', $lead->source_code ?? '') == $code ? 'selected' : '' }}>

                                                {{ $name }}

                                            </option>

                                        @endforeach

                                    </select>

                                </div>


                                <div class="col-md-3 mb-3">

                                    <label for="f-referral_details">

                                        Referred By

                                    </label>

                                    <input id="f-referral_details" type="text" name="referral_details" class="form-control"
                                        value="{{ old('referral_details', $lead->referral_details) }}">

                                </div>

                                <div class="col-md-3 mb-3">

                                    <label for="expected_delivery_date">

                                        Expected Delivery Date

                                    </label>

                                    <input
    type="text"
    name="expected_delivery_date"
    id="expected_delivery_date"
    class="form-control"
    value="{{ old(
        'expected_delivery_date',
        $lead->expected_delivery_date
            ? \Carbon\Carbon::parse($lead->expected_delivery_date)->format(app(\App\Services\DateFormatService::class)->phpFormat())
            : ''
    ) }}"
    placeholder="{{ app(\App\Services\DateFormatService::class)->phpFormat() }}"
    autocomplete="off">
                                </div>

                                <div class="col-md-3 mb-3">

                                    <label for="f-priority">

                                        Priority

                                    </label>

                                    <select id="f-priority" name="priority" class="form-control form-select">

                                        <option value="medium" {{ old('priority', $lead->priority) == 'medium' ? 'selected' : '' }}>Medium</option>

                                        <option value="high" {{ old('priority', $lead->priority) == 'high' ? 'selected' : '' }}>
                                            High</option>

                                        <option value="low" {{ old('priority', $lead->priority) == 'low' ? 'selected' : '' }}>
                                            Low
                                        </option>

                                    </select>

                                </div>



                                <div class="col-md-12 mb-3">

                                    <label for="f-notes">

                                        Notes

                                    </label>

                                    <textarea id="f-notes" name="notes" rows="4"
                                        class="form-control">{{ old('notes', $lead->notes) }}</textarea>

                                </div>

                                <div class="col-md-3 mb-3">
                                    <label for="f-status">Status</label>

                                    <select id="f-status" name="status" class="form-control">
                                        <option value="new" {{ old('status', $lead->status) == 'new' ? 'selected' : '' }}>New
                                        </option>
                                        <option value="contacted" {{ old('status', $lead->status) == 'contacted' ? 'selected' : '' }}>Contacted</option>
                                        <option value="qualified" {{ old('status', $lead->status) == 'qualified' ? 'selected' : '' }}>Qualified</option>
                                    </select>
                                </div>





                                <div class="mt-4">

                                    <button type="submit" class="btn btn-success btn-lg px-5">

                                        <i class="la la-save"></i>

                                        Update Lead

                                    </button>

                                    <a href="{{ backpack_url('sales/lead') }}" class="btn btn-secondary btn-lg">

                                        Cancel

                                    </a>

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



        const SITE_DATE_FORMAT = '@php echo app(\App\Services\DateFormatService::class)->phpFormat(); @endphp';

        $(document).ready(function () {
            flatpickr("#expected_delivery_date", {
                dateFormat: SITE_DATE_FORMAT,
                allowInput: true,
                minDate: "today"
            });

            if (!$('#model_code').val()) {
                $('#variant_code').prop('disabled', true);
            }

            if (!$('#variant_code').val()) {
                $('#color_code').prop('disabled', true);
            }

        });

        $('#segment_code').on('change', function () {

            let segmentCode = $(this).val();

            $('#model_code')
                .prop('disabled', true)
                .html('<option value="">Loading...</option>');

            $('#variant_code')
                .prop('disabled', true)
                .html('<option value="">Select Variant</option>');

            $('#color_code')
                .prop('disabled', true)
                .html('<option value="">Select Color</option>');

            if (segmentCode == '') {

                $('#model_code')
                    .html('<option value="">Select Model</option>');

                return;
            }

            $.ajax({

                url: "{{ backpack_url('sales/lead/models') }}/" + encodeURIComponent(segmentCode),

                type: "GET",

                dataType: "json",

                success: function (response) {

                    let options = '<option value="">Select Model</option>';

                    $.each(response, function (code, name) {

                        options += '<option value="' + code + '">' + name + '</option>';

                    });

                    $('#model_code')
                        .html(options)
                        .prop('disabled', false);

                },

                error: function () {

                    $('#model_code')
                        .html('<option value="">No Model Found</option>');

                }

            });

        });

        $('#model_code').on('change', function () {

            let modelCode = $(this).val();

            $('#variant_code')
                .prop('disabled', true)
                .html('<option value="">Loading...</option>');

            $('#color_code')
                .prop('disabled', true)
                .html('<option value="">Select Color</option>');

            if (modelCode == '') {

                $('#variant_code')
                    .html('<option value="">Select Variant</option>');

                return;

            }

            $.ajax({

                url:
                    "{{ backpack_url('sales/lead/variants') }}/" +
                    encodeURIComponent(modelCode),

                type: "GET",

                dataType: "json",

                success: function (response) {

                    let options =
                        '<option value="">Select Variant</option>';

                    $.each(response, function (code, name) {

                        options +=
                            '<option value="' +
                            code +
                            '">' +
                            name +
                            '</option>';

                    });

                    $('#variant_code')
                        .html(options)
                        .prop('disabled', false);

                },

                error: function () {

                    $('#variant_code')
                        .html('<option value="">No Variant Found</option>');

                }

            });

        });

        $('#variant_code').on('change', function () {

            let variantCode = $(this).val();

            $('#color_code')
                .prop('disabled', true)
                .html('<option value="">Loading...</option>');

            if (variantCode == '') {

                $('#color_code')
                    .html('<option value="">Select Color</option>');

                return;

            }

            $.ajax({

                url:
                    "{{ backpack_url('sales/lead/colors') }}/" +
                    encodeURIComponent(variantCode),

                type: "GET",

                dataType: "json",

                success: function (response) {

                    let options =
                        '<option value="">Select Color</option>';

                    $.each(response, function (code, name) {

                        options +=
                            '<option value="' +
                            code +
                            '">' +
                            name +
                            '</option>';

                    });

                    $('#color_code')
                        .html(options)
                        .prop('disabled', false);

                },

                error: function () {

                    $('#color_code')
                        .html('<option value="">No Color Found</option>');

                }

            });

        });

    </script>

@endpush