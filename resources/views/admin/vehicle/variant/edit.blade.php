@extends(backpack_view('blank'))

@section('title', 'Edit Variant - ' . $variant->oem_name)

@section('content')

                <div class="container-fluid">
                    <x-ui.page-header title="Edit Variant" pretitle="Vehicle · Variants" :pretitle-url="route('vehicle.variant.index')" />

                    <div class="card">

                        <div class="card-header"><h3 class="card-title">Details</h3></div>

                        <div class="card-body">

                            <form method="POST" action="{{ backpack_url('vehicle/variant/' . $variant->id) }}">
                                @if ($errors->any())

                                    <div class="alert alert-danger">

                                        <ul class="mb-0">

                                            @foreach ($errors->all() as $error)

                                                <li>{{ $error }}</li>

                                            @endforeach

                                        </ul>

                                    </div>

                                @endif

                                @csrf
                                @method('PUT')

                                <div class="row">

                                    <div class="col-12">
                                        <h5>Vehicle Hierarchy</h5>
                                        <hr>
                                    </div>

                                    <div class="col-md-4 mb-3">

                                        <label for="segment_code">Segment *</label>

                                        <select name="segment_code" id="segment_code" class="form-control form-select" required>

                                            <option value="">
                                                Select Segment
                                            </option>

                                            @foreach($segments as $code => $name)

                                                <option value="{{ $code }}" {{ old('segment_code', $variant->segment_code) == $code ? 'selected' : '' }}>

                                                    {{ $name }}

                                                </option>

                                            @endforeach

                                        </select>

                                    </div>

                                    <div class="col-md-4 mb-3">

                                        <label for="sub_segment_code">Sub Segment *</label>

                                        <select name="sub_segment_code" id="sub_segment_code" class="form-control form-select" required>

                                            <option value="">
                                                Select Sub Segment
                                            </option>

                                            @foreach($subSegments as $sub)

                                                <option
                                                    value="{{ $sub->code }}"
                                                    {{ old('sub_segment_code', $variant->sub_segment_code) == $sub->code ? 'selected' : '' }}>
                                                    {{ $sub->name }}
                                                </option>

                                            @endforeach

                                        </select>

                                    </div>

                                    <div class="col-md-4 mb-3">

                                        <label for="model_code">Vehicle Model *</label>

                                        <select name="model_code" id="model_code" class="form-control form-select" required>

                                            <option value="">
                                                Select Model
                                            </option>

                                            @foreach($models as $model)

                                                <option value="{{ $model->code }}" {{ old('model_code', $variant->model_code) == $model->code ? 'selected' : '' }}>

                                                    {{ $model->name }}

                                                </option>

                                            @endforeach

                                        </select>

                                        </div>

                                        <div class="col-12 mt-3">
                                            <h5>Variant Information</h5>
                                            <hr>
                                    </div>
                                                        <div class="col-md-4 mb-3">

                                        <label for="f-code">Variant Code *</label>

                                        <input id="f-code"
                                            type="text"
                                            name="code" readonly title="The code is referenced by other records and cannot be changed"
                                            class="form-control"
                                            value="{{ old('code', $variant->code) }}"
                                            required>

                                    </div>

                                <div class="col-md-4 mb-3">
                                    <label for="color">Colour</label>
                                    <input type="text" id="color" name="color" class="form-control" value="{{ old('color', $variant->color) }}" maxlength="255">
                                    <small class="text-body-secondary">Each colour is its own variant row with the same variant code.</small>
                                </div>

                                <div class="col-md-4 mb-3">
                                    <label for="color_code">Colour Code</label>
                                    <input type="text" id="color_code" name="color_code" class="form-control text-uppercase" value="{{ old('color_code', $variant->color_code) }}" maxlength="10">
                                </div>

                                <div class="col-md-4 mb-3">
                                    {{-- DEC-205: the colour's RGB hex --}}
                                    <x-ui.colour-picker name="color_hex" :value="old('color_hex', $variant->color_hex)" :guess-from="old('color', $variant->color)" :label="__('vehicle.fields.color_hex')" />
                                </div>

                                    <div class="col-md-4 mb-3">

                                        <label for="f-oem_name">OEM Name *</label>

                                        <input id="f-oem_name"
                                            type="text"
                                            name="oem_name"
                                            class="form-control"
                                            value="{{ old('oem_name', $variant->oem_name) }}"
                                            required>

                                    </div>

                                    <div class="col-md-4 mb-3">

                                        <label for="f-custom_name">Custom Name</label>

                                        <input id="f-custom_name"
                                            type="text"
                                            name="custom_name"
                                            class="form-control"
                                            value="{{ old('custom_name', $variant->custom_name) }}">

                                    </div>

                                    <div class="col-md-4 mb-3">

                                        <label for="f-display_name">Display Name</label>

                                        <input id="f-display_name"
                                            type="text"
                                            name="display_name"
                                            class="form-control"
                                            value="{{ old('display_name', $variant->display_name) }}">

                                    </div>

                                    <div class="col-md-4 mb-3">

                                        <label for="f-taxi_price">Taxi Price</label>

                                        <x-ui.select name="taxi_price" id="f-taxi_price" :options="$taxiPrices" :selected="$variant->taxi_price" placeholder="Yes / No" />{{-- DEC-275 --}}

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
                                                    {{ old('permit_id', $variant->permit_id) == $itemId ? 'selected' : '' }}>

                                                    {{ $itemLabel }}

                                                </option>

                                            @endforeach

                                        </select>

                                    </div>

                                    <div class="col-md-4 mb-3">

                                        <label for="f-fuel_type_id">Fuel Type</label>

                                        <select id="f-fuel_type_id" name="fuel_type_id" class="form-control form-select">

                                            <option value="">
                                                Select Fuel Type
                                            </option>

                                            @foreach($fuelTypes as $itemId => $itemLabel)

                                                <option value="{{ $itemId }}" {{ old('fuel_type_id', $variant->fuel_type_id) == $itemId ? 'selected' : '' }}>

                                                    {{ $itemLabel }}

                                                </option>

                                            @endforeach

                                        </select>

                                    </div>

                                    <div class="col-md-4 mb-3">

                    <label for="f-body_type_id">Body Type</label>

                    <select id="f-body_type_id" name="body_type_id"
                            class="form-control form-select">

                        <option value="">Select Body Type</option>

                        @foreach($bodyTypes as $itemId => $itemLabel)

                            <option value="{{ $itemId }}"
                                {{ old('body_type_id', $variant->body_type_id) == $itemId ? 'selected' : '' }}>

                                {{ $itemLabel }}

                            </option>

                        @endforeach

                    </select>

                </div>

                <div class="col-md-4 mb-3">

                    <label for="f-body_make_id">Body Make</label>

                    <select id="f-body_make_id" name="body_make_id"
                            class="form-control form-select">

                        <option value="">Select Body Make</option>

                        @foreach($bodyMakes as $itemId => $itemLabel)

                            <option value="{{ $itemId }}"
                                {{ old('body_make_id', $variant->body_make_id) == $itemId ? 'selected' : '' }}>

                                {{ $itemLabel }}

                            </option>

                        @endforeach

                    </select>

                </div>

                <div class="col-md-4 mb-3">

                    <label for="f-status_id">Status</label>

                    <select id="f-status_id" name="status_id" class="form-control form-select">

                        <option value="">Select Status</option>

                        @foreach($statuses as $itemId => $itemLabel)

                            <option value="{{ $itemId }}" {{ old('status_id', $variant->status_id) == $itemId ? 'selected' : '' }}>

                                {{ $itemLabel }}

                            </option>

                        @endforeach

                    </select>

                </div>
            <div class="col-md-4 mb-3">
                <label for="f-seating_capacity">Seating Capacity</label>
                <input id="f-seating_capacity" type="number" name="seating_capacity" class="form-control"
                    value="{{ old('seating_capacity', $variant->seating_capacity) }}">
            </div>

            <div class="col-md-4 mb-3">
                <label for="f-wheels">Wheels</label>
                <input id="f-wheels" type="number" name="wheels" class="form-control" value="{{ old('wheels', $variant->wheels) }}">
            </div>

            <div class="col-md-4 mb-3">
                <label for="f-gvw">GVW</label>
                <input id="f-gvw" type="number" name="gvw" class="form-control" value="{{ old('gvw', $variant->gvw) }}">
            </div>
        <div class="col-md-4 mb-3">
            <label for="f-cc_capacity">CC Capacity</label>
            <input id="f-cc_capacity" type="text" name="cc_capacity" class="form-control" value="{{ old('cc_capacity', $variant->cc_capacity) }}">
        </div>

        <div class="col-md-4 mb-3">
            <label for="f-transmission">Transmission</label>
            <x-ui.select name="transmission" id="f-transmission" :options="$transmissions" :selected="$transmissionValue" />{{-- DEC-275: from the TRANSMISSION key values --}}
        </div>

        <div class="col-md-4 mb-3">
            <label for="f-drivetrain">Drivetrain</label>
            <x-ui.select name="drivetrain" id="f-drivetrain" :options="$drivetrains" :selected="$drivetrainValue" />{{-- DEC-275: from the DRIVETRAIN key values --}}
        </div><div class="col-md-4 mb-3">

            <label for="f-csd_index">CSD Index</label>

            <input id="f-csd_index" type="text" name="csd_index" class="form-control" value="{{ old('csd_index', $variant->csd_index) }}">

        </div>

        <div class="col-md-2 mb-3">

            <label for="f-is_csd">CSD</label>

            <input type="hidden" name="is_csd" value="0">

            <input id="f-is_csd" type="checkbox" name="is_csd" value="1" {{ old('is_csd', $variant->is_csd) ? 'checked' : '' }}>

        </div>

        {{-- DEC-278: no Active switch — the Status is the only on-sale flag --}}

        </div>
    <button type="submit" class="btn btn-success">

        Update Variant

    </button>

    <a href="{{ backpack_url('vehicle/variant') }}" class="btn btn-secondary">

        Cancel

    </a>

    </form>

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

    @basset('https://cdn.jsdelivr.net/npm/sweetalert2@11.14.5/dist/sweetalert2.all.min.js')

    <script>

        $(document).ready(function () {

            // DEC-278: the Active switch (and its colour warning) is gone — the Status is the only on-sale flag

        });

    </script>

@endpush