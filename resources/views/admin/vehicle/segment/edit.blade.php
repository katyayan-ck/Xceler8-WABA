@extends(backpack_view('blank'))

@section('title', 'Edit Segment - ' . $segment->name)

@section('content')
<div class="container-fluid">
    <x-ui.page-header title="Edit Segment Information" pretitle="Vehicle · Segments" :pretitle-url="route('vehicle.segment.index')" />
    <div class="row">
        <div class="col-12">

            <div class="card">
                <div class="card-header"><h3 class="card-title">Details</h3></div>
                <div class="card-body">

                    <form method="POST" action="{{ backpack_url('vehicle/segment/' . $segment->id) }}">
                        @csrf
                        @method('PUT')

                        <div class="row">

                            <!-- Read Only Section -->
                            <div class="col-md-12 mb-4">
                                <div class="row">
                                    <div class="col-md-3">
                                        <div class="form-label fw-bold">Segment ID</div>
                                        <div class="readonly-value">{{ $segment->id }}</div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="form-label fw-bold">Created At</div>
                                        <div class="readonly-value">
                                            {{ site_datetime($segment->created_at, '—') }}
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {{-- <!-- Editable Fields -->
                            <div class="col-md-4 mb-3">
                                <label for="f-brand_code">Brand <span class="text-danger">*</span></label>
                                <select id="f-brand_code" name="brand_code" class="form-control form-select" required>
                                    <option value="">Select Brand</option>
                                    @foreach($brands as $brand)
                                    <option value="{{ $brand->code }}" {{ old('brand_code', $segment->brand_code) ==
                                        $brand->code ? 'selected' : '' }}>
                                        {{ $brand->name }}
                                    </option>
                                    @endforeach
                                </select>
                            </div> --}}

                            <div class="col-md-4 mb-3">
                                <label for="f-code">Segment Code <span class="text-danger">*</span></label>
                                <input id="f-code" type="text" name="code" readonly title="The code is referenced by other records and cannot be changed" class="form-control text-uppercase text-uppercase"
                                    value="{{ old('code', $segment->code) }}" maxlength="5" required
                                   >
                                <small class="text-muted">e.g. HATCH, SUVXX, SEDAN, MPVXX</small>
                            </div>

                            <div class="col-md-4 mb-3">
                                <label for="f-name">Segment Name <span class="text-danger">*</span></label>
                                <input id="f-name" type="text" name="name" class="form-control"
                                    value="{{ old('name', $segment->name) }}" required>
                            </div>

                            {{-- <div class="col-md-11 mb-3">
                                <label for="f-description">Description</label>
                                <textarea id="f-description" name="description" class="form-control"
                                    rows="3">{{ old('description', $segment->description) }}</textarea>
                            </div> --}}

                            <div class="col-md-1 mb-3">
                                <label for="f-is_active" class="form-label">Is Active?</label>
                                <div class="form-check form-switch">
                                    <input type="hidden" name="is_active" value="0">
                                    <input id="f-is_active" type="checkbox" name="is_active" value="1" class="form-check-input" {{
                                        old('is_active', $segment->is_active) ? 'checked' : '' }}>
                                </div>
                            </div>

                            @include('admin.vehicle.segment._waba_fields', ['segment' => $segment])

                        </div>

                        <div class="mt-4">
                            <button type="submit" class="btn btn-success btn-lg px-5">
                                <i class="la la-save"></i> Update Segment
                            </button>
                            <a href="{{ backpack_url('vehicle/segment') }}" class="btn btn-secondary btn-lg">Cancel</a>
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

    const activeSubSegments =
        @json($activeSubSegments ?? []);

    $('input[type="checkbox"][name="is_active"]').on('change', function () {

        if ($(this).is(':checked')) {
            return;
        }

        if (activeSubSegments.length === 0) {
            return;
        }

        let displaySubSegments =
            activeSubSegments.slice(0, 5);

        let html =
            '<ul class="text-start">';

        displaySubSegments.forEach(function(item) {

            html += '<li>' + item + '</li>';

        });

        if (activeSubSegments.length > 5) {

            html +=
                '<li><strong>+' +
                (activeSubSegments.length - 5) +
                ' more...</strong></li>';
        }

        html += '</ul>';

        Swal.fire({
            icon: 'warning',
            title: 'Cannot Deactivate Segment',
            html:
                '<p>Please deactivate the following active Sub Segments first:</p>'
                + html,
            confirmButtonText: 'OK'
        });

        $(this).prop('checked', true);
    });

});

</script>

@endpush