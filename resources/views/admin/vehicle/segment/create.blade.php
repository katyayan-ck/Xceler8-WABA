@extends(backpack_view('blank'))

@section('title', 'Add New Segment')

@section('content')
<div class="container-fluid">
    <x-ui.page-header title="Add New Segment" pretitle="Vehicle · Segments" :pretitle-url="route('vehicle.segment.index')" />
    <div class="row">
        <div class="col-12">

            <div class="card">
                <div class="card-header"><h3 class="card-title">Details</h3></div>
                <div class="card-body">

                    <form method="POST" action="{{ backpack_url('vehicle/segment') }}">
                        @csrf

                        <div class="row">

                            {{-- <div class="col-md-4 mb-3">
                                <label for="f-brand_code">Brand <span class="text-danger">*</span></label>
                                <select id="f-brand_code" name="brand_code" class="form-control form-select" required>
                                    <option value="">Select Brand</option>
                                    @foreach($brands as $brand)
                                    <option value="{{ $brand->code }}" {{ old('brand_code')==$brand->id ? 'selected' : ''
                                        }}>
                                        {{ $brand->name }}
                                    </option>
                                    @endforeach
                                </select>
                            </div> --}}

                            <div class="col-md-4 mb-3">
                                <label for="f-code">Segment Code <span class="text-danger">*</span></label>
                                <input id="f-code" type="text" name="code" class="form-control text-uppercase text-uppercase"
                                    value="{{ old('code') }}" maxlength="5" required>
                                <small class="text-muted">e.g. HATCH, SUVXX, SEDAN, MPVXX</small>
                            </div>

                            <div class="col-md-4 mb-3">
                                <label for="f-name">Segment Name <span class="text-danger">*</span></label>
                                <input id="f-name" type="text" name="name" class="form-control" value="{{ old('name') }}" required>
                            </div>

                            {{-- <div class="col-md-11 mb-3">
                                <label for="f-description">Description</label>
                                <textarea id="f-description" name="description" class="form-control"
                                    rows="3">{{ old('description') }}</textarea>
                            </div> --}}

                            <div class="col-md-1 mb-3">
                                <label for="f-is_active" class="form-label">Is Active?</label>
                                <div class="form-check form-switch">
                                    <input type="hidden" name="is_active" value="0">
                                    <input id="f-is_active" type="checkbox" name="is_active" value="1" class="form-check-input" {{
                                        old('is_active', true) ? 'checked' : '' }}>
                                </div>
                            </div>

                            @include('admin.vehicle.segment._waba_fields', ['segment' => null])

                        </div>

                        <div class="mt-4">
                            <button type="submit" class="btn btn-success btn-lg px-5">
                                <i class="la la-save"></i> Create Segment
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