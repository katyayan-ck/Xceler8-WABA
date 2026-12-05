@extends(backpack_view('blank'))

@section('title', 'Add New Vehicle Model')

@section('content')
    <div class="container-fluid">
        <x-ui.page-header title="Add New Vehicle Model" pretitle="Vehicle · Models" :pretitle-url="route('vehicle.model.index')" />
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header"><h3 class="card-title">Details</h3></div>
                    <div class="card-body">

                        <form method="POST" action="{{ backpack_url('vehicle/model') }}">
                            @csrf

                            <div class="row">

                                <div class="col-md-4 mb-3">
                                    <label for="segment_code">Segment <span class="text-danger">*</span></label>
                                    <select name="segment_code" id="segment_code" class="form-control form-select" required>
                                        <option value="">Select Segment</option>
                                        @foreach($segments as $segment)
                                            <option value="{{ $segment->code }}" {{ old('segment_code') == $segment->code ? 'selected' : '' }}>
                                                {{ $segment->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="col-md-4 mb-3">
                                    <label for="sub_segment_code">Sub Segment <span class="text-muted">(Optional)</span></label>
                                    <select name="sub_segment_code" id="sub_segment_code" class="form-control form-select">
                                        <option value="">Select Sub Segment</option>
                                    </select>
                                </div>

                                <div class="col-md-4 mb-3">
                                    <label for="f-oem_name">OEM Code</label>
                                    <input id="f-oem_name" type="text" name="oem_name" class="form-control text-uppercase text-uppercase"
                                        value="{{ old('oem_name') }}">
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label for="f-code">Model Name <span class="text-danger">*</span></label>
                                    <input id="f-code" type="text" name="code" class="form-control text-uppercase text-uppercase"
                                        value="{{ old('code') }}" required>
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label for="f-name">Custom Name</label>
                                    <input id="f-name" type="text" name="name" class="form-control"
                                        value="{{ old('name') }}">
                                </div>

                                <div class="col-md-2 mb-3">
                                    <label for="f-is_active" class="form-label">Is Active?</label>
                                    <div class="form-check form-switch">
                                        <input type="hidden" name="is_active" value="0">
                                        <input id="f-is_active" type="checkbox" name="is_active" value="1" 
                                               class="form-check-input" {{ old('is_active', true) ? 'checked' : '' }}>
                                    </div>
                                </div>

                            </div>

                            <div class="mt-4">
                                <button type="submit" class="btn btn-success btn-lg px-5">
                                    <i class="la la-save"></i> Create Vehicle Model
                                </button>
                                <a href="{{ backpack_url('vehicle/model') }}" class="btn btn-secondary btn-lg">Cancel</a>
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
$(document).ready(function () {

    $('#segment_code').on('change', function () {
        let segmentCode = $(this).val();

        $('#sub_segment_code').html('<option value="">Loading...</option>');

        if (segmentCode) {
            $.ajax({
                url: "{{ backpack_url('vehicle/model/sub-segments') }}/" + segmentCode,
                type: "GET",
                success: function (response) {
                    let options = '<option value="">Select Sub Segment</option>';
                    $.each(response, function (index, sub) {
                        options += `<option value="${sub.code}">${sub.name} (${sub.code})</option>`;
                    });
                    $('#sub_segment_code').html(options);
                }
            });
        } else {
            $('#sub_segment_code').html('<option value="">Select Sub Segment</option>');
        }
    });

    if ($('#segment_code').val()) {
        $('#segment_code').trigger('change');
    }
});
</script>
@endpush