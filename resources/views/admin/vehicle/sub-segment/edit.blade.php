@extends(backpack_view('blank'))

@section('title', 'Edit Sub Segment - ' . $subsegment->name)

@section('content')
<div class="container-fluid">
    <x-ui.page-header title="Edit Sub Segment Information" pretitle="Vehicle · Sub-segments" :pretitle-url="route('vehicle.sub-segment.index')" />
    <div class="row">
        <div class="col-12">

            <div class="card">
                <div class="card-header"><h3 class="card-title">Details</h3></div>
                <div class="card-body">

                    <form method="POST" action="{{ backpack_url('vehicle/sub-segment/' . $subsegment->id) }}">
                        @csrf
                        @method('PUT')

                        <div class="row">

                            <!-- Read Only Section -->
                            <div class="col-md-12 mb-4">
                                <div class="row">
                                    <div class="col-md-3">
                                        <div class="form-label fw-bold">Sub Segment ID</div>
                                        <div class="readonly-value">{{ $subsegment->id }}</div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="form-label fw-bold">Created At</div>
                                        <div class="readonly-value">
                                            {{ site_datetime($subsegment->created_at, '—') }}
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Editable Fields -->
                            <div class="col-md-4 mb-3">
                                <label for="f-segment_code">Segment <span class="text-danger">*</span></label>
                                <select id="f-segment_code" name="segment_code" class="form-control form-select" required>
                                    <option value="">Select Segment</option>
                                    @foreach($segments as $segment)
                                    <option value="{{ $segment->code }}" {{ old('segment_code', $subsegment->segment_code) ==
                                        $segment->code ? 'selected' : '' }}>
                                        {{ $segment->name }} ({{ $segment->code }})
                                    </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-md-4 mb-3">
                                <label for="f-code">Sub Segment Code <span class="text-danger">*</span></label>
                                <input id="f-code" type="text" name="code" readonly title="The code is referenced by other records and cannot be changed" class="form-control text-uppercase text-uppercase"
                                    value="{{ old('code', $subsegment->code) }}" maxlength="5" required
                                   >
                                <small class="text-muted">e.g. MICRO, COMPT, PREMM, ENTRY</small>
                            </div>

                            <div class="col-md-4 mb-3">
                                <label for="f-name">Sub Segment Name <span class="text-danger">*</span></label>
                                <input id="f-name" type="text" name="name" class="form-control"
                                    value="{{ old('name', $subsegment->name) }}" required>
                            </div>

                            <div class="col-md-11 mb-3">
                                <label for="f-description">Description</label>
                                <textarea id="f-description" name="description" class="form-control"
                                    rows="3">{{ old('description', $subsegment->description) }}</textarea>
                            </div>

                            <div class="col-md-1 mb-3">
                                <label for="f-is_active" class="form-label">Is Active?</label>
                                <div class="form-check form-switch">
                                    <input type="hidden" name="is_active" value="0">
                                    <input id="f-is_active" type="checkbox" name="is_active" value="1" class="form-check-input" {{
                                        old('is_active', $subsegment->is_active) ? 'checked' : '' }}>
                                </div>
                            </div>

                        </div>

                        <div class="mt-4">
                            <button type="submit" class="btn btn-success btn-lg px-5">
                                <i class="la la-save"></i> Update Sub Segment
                            </button>
                            <a href="{{ backpack_url('vehicle/sub-segment') }}" class="btn btn-secondary btn-lg">Cancel</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
@push('after_scripts')

@basset('https://cdn.jsdelivr.net/npm/sweetalert2@11.14.5/dist/sweetalert2.all.min.js')

<script>

$(document).ready(function () {

    const activeModels =
        @json($activeModels ?? []);

    $('input[type="checkbox"][name="is_active"]').on('change', function () {

        if ($(this).is(':checked')) {
            return;
        }

        if (activeModels.length === 0) {
            return;
        }

        let displayModels =
            activeModels.slice(0, 5);

        let html =
            '<ul class="text-start">';

        displayModels.forEach(function(item) {

            html += '<li>' + item + '</li>';

        });

        if (activeModels.length > 5) {

            html +=
                '<li><strong>+' +
                (activeModels.length - 5) +
                ' more...</strong></li>';
        }

        html += '</ul>';

        Swal.fire({
            icon: 'warning',
            title: 'Cannot Deactivate Sub Segment',
            html:
                '<p>Please deactivate the following active Models first:</p>'
                + html,
            confirmButtonText: 'OK'
        });

        $(this).prop('checked', true);
    });

});

</script>

@endpush