@extends(backpack_view('blank'))

@section('title', 'Add New Variant')

@section('content')

    <div class="container-fluid">
        <x-ui.page-header title="Add New Variant" pretitle="Vehicle · Variants" :pretitle-url="route('vehicle.variant.index')" />

        <div class="row">

            <div class="col-12">

                <div class="card">

                    <div class="card-header"><h3 class="card-title">Details</h3></div>

                    <div class="card-body">

                        @if ($errors->any())
                            <div class="alert alert-danger">
                                <ul class="mb-0">
                                    @foreach ($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        <form method="POST"
                              action="{{ backpack_url('vehicle/variant') }}">

                            @csrf

                            <div class="row">

                                <div class="col-12">
                                    <h5 class="xl-section-title">
                                        Vehicle Hierarchy
                                    </h5>
                                </div>

                                <div class="col-md-4 mb-3">

                                    <label for="segment_code" class="form-label">
                                        Segment *
                                    </label>

                                    <select
                                        name="segment_code"
                                        id="segment_code"
                                        class="form-control form-select"
                                        required>

                                        <option value="">
                                            Select Segment
                                        </option>

                                        @foreach($segments as $code => $name)

                                            <option
                                                value="{{ $code }}"
                                                {{ old('segment_code') == $code ? 'selected' : '' }}>

                                                {{ $name }}

                                            </option>

                                        @endforeach

                                    </select>

                                </div>

                                <div class="col-md-4 mb-3">

                                    <label for="sub_segment_code" class="form-label">
                                        Sub Segment *
                                    </label>

                                    <select
                                        name="sub_segment_code"
                                        id="sub_segment_code"
                                        class="form-control form-select"
                                        required>

                                        <option value="">
                                            Select Sub Segment
                                        </option>

                                    </select>

                                </div>

                                <div class="col-md-4 mb-3">

                                    <label for="model_code" class="form-label">
                                        Vehicle Model *
                                    </label>

                                    <select
                                        name="model_code"
                                        id="model_code"
                                        class="form-control form-select"
                                        required>

                                        <option value="">
                                            Select Model
                                        </option>

                                    </select>

                                </div>

                                <div class="col-12 mt-2">
                                    <h5 class="xl-section-title">
                                        Variant Information
                                    </h5>
                                </div>

                                <div class="col-md-4 mb-3">

                                    <label for="f-code" class="form-label">
                                        Variant Code *
                                    </label>

                                    <input id="f-code"
                                        type="text"
                                        name="code"
                                        value="{{ old('code') }}"
                                        class="form-control"
                                        required>

                                </div>

                                <div class="col-md-4 mb-3">
                                    <label for="color">Colour</label>
                                    <input type="text" id="color" name="color" class="form-control" value="{{ old('color') }}" maxlength="255">
                                    <small class="text-body-secondary">Each colour is its own variant row with the same variant code.</small>
                                </div>

                                <div class="col-md-4 mb-3">
                                    <label for="color_code">Colour Code</label>
                                    <input type="text" id="color_code" name="color_code" class="form-control text-uppercase" value="{{ old('color_code') }}" maxlength="10">
                                </div>

                                <div class="col-md-4 mb-3">
                                    {{-- DEC-205: the colour's RGB hex --}}
                                    <x-ui.colour-picker name="color_hex" :value="old('color_hex')" :guess-from="old('color')" :label="__('vehicle.fields.color_hex')" />
                                </div>

                                <div class="col-md-4 mb-3">

                                    <label for="f-oem_name" class="form-label">
                                        Variant Name *
                                    </label>

                                    <input id="f-oem_name"
                                        type="text"
                                        name="oem_name"
                                        value="{{ old('name') }}"
                                        class="form-control"
                                        required>

                                </div>

                                <div class="col-md-4 mb-3">

                                    <label for="f-custom_name" class="form-label">
                                        Custom Name
                                    </label>

                                    <input id="f-custom_name"
                                        type="text"
                                        name="custom_name"
                                        value="{{ old('custom_name') }}"
                                        class="form-control">

                                </div>

                                <div class="col-md-4 mb-3">

                                    <label for="f-display_name">Display Name</label>

                                    <input id="f-display_name" type="text" name="display_name" value="{{ old('display_name') }}" class="form-control">

                                </div>

                                <div class="col-md-4 mb-3">

    <label for="f-taxi_price">Taxi Price</label>

    <x-ui.select name="taxi_price" id="f-taxi_price" :options="$taxiPrices" :selected="null" placeholder="Yes / No" />{{-- DEC-275 --}}

</div>


                                                            <div class="col-12 mt-2">
                                    <h5 class="xl-section-title">
                                        Vehicle Attributes
                                    </h5>
                                </div>

                                <div class="col-md-4 mb-3">

                                    <label for="f-permit_id">Permit</label>

                                    <select id="f-permit_id"
                                        name="permit_id"
                                        class="form-control form-select">

                                        <option value="">
                                            Select Permit
                                        </option>

                                        @foreach($permits as $itemId => $itemLabel)

                                            <option
                                                value="{{ $itemId }}"
                                                {{ old('permit_id') == $itemId ? 'selected' : '' }}>

                                                {{ $itemLabel }}

                                            </option>

                                        @endforeach

                                    </select>

                                </div>

                                <div class="col-md-4 mb-3">

                                    <label for="f-fuel_type_id">Fuel Type</label>

                                    <select id="f-fuel_type_id"
                                        name="fuel_type_id"
                                        class="form-control form-select">

                                        <option value="">
                                            Select Fuel Type
                                        </option>

                                        @foreach($fuelTypes as $itemId => $itemLabel)

                                            <option
                                                value="{{ $itemId }}"
                                                {{ old('fuel_type_id') == $itemId ? 'selected' : '' }}>

                                                {{ $itemLabel }}

                                            </option>

                                        @endforeach

                                    </select>

                                </div>

                                <div class="col-md-4 mb-3">

                                    <label for="f-body_type_id">Body Type</label>

                                    <select id="f-body_type_id"
                                        name="body_type_id"
                                        class="form-control form-select">

                                        <option value="">
                                            Select Body Type
                                        </option>

                                        @foreach($bodyTypes as $itemId => $itemLabel)

                                            <option
                                                value="{{ $itemId }}"
                                                {{ old('body_type_id') == $itemId ? 'selected' : '' }}>

                                                {{ $itemLabel }}

                                            </option>

                                        @endforeach

                                    </select>

                                </div>

                                <div class="col-md-4 mb-3">

                                    <label for="f-body_make_id">Body Make</label>

                                    <select id="f-body_make_id"
                                        name="body_make_id"
                                        class="form-control form-select">

                                        <option value="">
                                            Select Body Make
                                        </option>

                                        @foreach($bodyMakes as $itemId => $itemLabel)

                                            <option
                                                value="{{ $itemId }}"
                                                {{ old('body_make_id') == $itemId ? 'selected' : '' }}>

                                                {{ $itemLabel }}

                                            </option>

                                        @endforeach

                                    </select>

                                </div>

                                <div class="col-md-4 mb-3">

                                    <label for="f-status_id">Status</label>

                                    <select id="f-status_id"
                                        name="status_id"
                                        class="form-control form-select">

                                        <option value="">
                                            Select Status
                                        </option>

                                        @foreach($statuses as $itemId => $itemLabel)

                                            <option
                                                value="{{ $itemId }}"
                                                {{ old('status_id') == $itemId ? 'selected' : '' }}>

                                                {{ $itemLabel }}

                                            </option>

                                        @endforeach

                                    </select>

                                </div>

                                <div class="col-12 mt-2">
                                    <h5 class="xl-section-title">
                                        Technical Details
                                    </h5>
                                </div>

                                <div class="col-md-4 mb-3">
                                    <label for="f-seating_capacity">Seating Capacity</label>
                                    <input id="f-seating_capacity" type="number"
                                           name="seating_capacity"
                                           value="{{ old('seating_capacity') }}"
                                           class="form-control">
                                </div>

                                <div class="col-md-4 mb-3">
                                    <label for="f-wheels">Wheels</label>
                                    <input id="f-wheels" type="number"
                                           name="wheels"
                                           value="{{ old('wheels') }}"
                                           class="form-control">
                                </div>

                                <div class="col-md-4 mb-3">
                                    <label for="f-gvw">GVW</label>
                                    <input id="f-gvw" type="number"
                                           name="gvw"
                                           value="{{ old('gvw') }}"
                                           class="form-control">
                                </div>

                                <div class="col-md-4 mb-3">
                                    <label for="f-cc_capacity">CC Capacity</label>
                                    <input id="f-cc_capacity" type="text"
                                           name="cc_capacity"
                                           value="{{ old('cc_capacity') }}"
                                           class="form-control">
                                </div>

                                <div class="col-md-4 mb-3">
                                    <label for="f-transmission">Transmission</label>
                                    <x-ui.select name="transmission" id="f-transmission" :options="$transmissions" :selected="$transmissionValue" />{{-- DEC-275: from the TRANSMISSION key values --}}
                                </div>

                                <div class="col-md-4 mb-3">
                                    <label for="f-drivetrain">Drivetrain</label>
                                    <x-ui.select name="drivetrain" id="f-drivetrain" :options="$drivetrains" :selected="$drivetrainValue" />{{-- DEC-275: from the DRIVETRAIN key values --}}
                                </div>

                                                            <div class="col-12 mt-2">
                                    <h5 class="xl-section-title">
                                        Status Settings
                                    </h5>
                                </div>

                                <div class="col-md-4 mb-3">

                                    <label for="f-csd_index">CSD Index</label>

                                    <input id="f-csd_index"
                                        type="text"
                                        name="csd_index"
                                        value="{{ old('csd_index') }}"
                                        class="form-control">

                                </div>

                                <div class="col-md-2 mb-3">

                                    <label for="f-is_csd" class="form-label">
                                        CSD Available?
                                    </label>

                                    <div class="form-check form-switch">

                                        <input
                                            type="hidden"
                                            name="is_csd"
                                            value="0">

                                        <input id="f-is_csd"
                                            type="checkbox"
                                            name="is_csd"
                                            value="1"
                                            class="form-check-input"
                                            {{ old('is_csd') ? 'checked' : '' }}>
                                    </div>

                                </div>
                                {{-- DEC-278: no Active switch — the Status is the only on-sale flag --}}

                            </div>

                            <div class="mt-4">

                                <button
                                    type="submit"
                                    class="btn btn-success btn-lg px-5">

                                    <i class="la la-save"></i>
                                    Create Variant

                                </button>

                                <a href="{{ backpack_url('vehicle/variant') }}"
                                   class="btn btn-secondary btn-lg">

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

    $('#segment_code').on('change', function () {

    let segmentCode = $(this).val();

    $('#sub_segment_code').html(
        '<option value="">Loading...</option>'
    );

    $('#model_code').html(
        '<option value="">Select Model</option>'
    );

    if (segmentCode) {

        $.ajax({

            url: "{{ backpack_url('vehicle/variant/subsegments') }}",

            type: "GET",

            data: {
                segment_code: segmentCode
            },

            success: function (response) {

                let options =
                    '<option value="">Select Sub Segment</option>';

                $.each(response, function (index, sub) {

                    options +=
                        `<option value="${sub.code}">
                            ${sub.name}
                        </option>`;

                });

                $('#sub_segment_code').html(options);

            }

        });

    } else {

        $('#sub_segment_code').html(
            '<option value="">Select Sub Segment</option>'
        );

    }

});

   $('#sub_segment_code').on('change', function () {

    let subSegmentCode = $(this).val();

    $('#model_code').html(
        '<option value="">Loading...</option>'
    );

    $.ajax({

        url: "{{ backpack_url('vehicle/variant/models') }}",

        type: "GET",

        data: {
            segment_code: $('#segment_code').val(),
            sub_segment_code: subSegmentCode
        },

        success: function (response) {

            let options =
                '<option value="">Select Model</option>';

            $.each(response, function (index, model) {

                options +=
                    `<option value="${model.code}">
                        ${model.name}
                    </option>`;

            });

            $('#model_code').html(options);

        }

    });

});

    </script>

@endpush