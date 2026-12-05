@extends(backpack_view('blank'))

@section('title', 'Add New Sub Segment')

@section('content')
    <div class="container-fluid">
        <x-ui.page-header title="Add New Sub Segment" pretitle="Vehicle · Sub-segments" :pretitle-url="route('vehicle.sub-segment.index')" />
        <div class="row">
            <div class="col-12">

                <div class="card">
                    <div class="card-header"><h3 class="card-title">Details</h3></div>
                    <div class="card-body">

                        <form method="POST" action="{{ backpack_url('vehicle/sub-segment') }}">
                            @csrf

                            <div class="row">
                                {{-- <div class="col-md-4 mb-3">
                                    <label for="brand_code">Brand <span class="text-danger">*</span></label>
                                    <select name="brand_code" id="brand_code" class="form-control form-select" required>
                                        <option value="">Select Brand</option>
                                        @foreach($brands as $brand)
                                            <option value="{{ $brand->code }}" {{ old('brand_code') == $brand->id ? 'selected' : ''
                                                                        }}>
                                                {{ $brand->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div> --}}
                                <div class="col-md-4 mb-3">
                                    <label for="segment_code">Segment <span class="text-danger">*</span></label>
                                    <select name="segment_code" id="segment_code" class="form-control form-select" required>
                                        <option value="">Select Segment</option>
                                        @foreach($segments as $segment)
                                            <option value="{{ $segment->code }}" {{ old('segment_code') == $segment->code ? 'selected' : '' }}>
                                                {{ $segment->name }}
                                                {{-- <small class="text-muted">({{ $segment->brand->name ?? 'N/A' }})</small> --}}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="f-name">Sub Segment Name <span class="text-danger">*</span></label>
                                    <input id="f-name" type="text" name="name" class="form-control" value="{{ old('name') }}" required>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="f-code">Sub Segment Code <span class="text-danger">*</span></label>
                                    <input id="f-code" type="text" name="code" class="form-control text-uppercase text-uppercase"
                                        value="{{ old('code') }}" maxlength="5" required>
                                    <small class="text-muted">e.g. MICRO, COMPT, PREMM, ENTRY</small>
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

                            </div>

                            <div class="mt-4">
                                <button type="submit" class="btn btn-success btn-lg px-5">
                                    <i class="la la-save"></i> Create Sub Segment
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