@extends(backpack_view('blank'))

@section('title', $title)

{{-- Schedule / update a test drive (DEC-131, restored from the Sales team build); saved through TestDriveService. --}}
@section('content')
@php($e = $entry ?? null)
<x-ui.page-header :title="$title" pretitle="Sales · Test Drives" :pretitle-url="route('sales.test-drive.index')" />

<form method="POST" action="{{ $e ? route('sales.test-drive.update', $e->id) : route('sales.test-drive.store') }}">
    @csrf
    @if ($e)
        @method('PUT')
    @endif

    <div class="card mb-3">
        <div class="card-header"><h3 class="card-title">Customer &amp; vehicle</h3></div>
        <div class="card-body">
            <div class="row g-3">
                @if ($e)
                    <div class="col-md-4">
                        <label for="td-no" class="form-label">Test Drive No.</label>
                        <input id="td-no" type="text" class="form-control" value="{{ $e->test_drive_no }}" readonly>
                    </div>
                @endif
                @foreach ([
                    ['enquiry_no', 'Enquiry No.', true, 50],
                    ['customer_name', 'Customer Name', true, 200],
                    ['customer_phone', 'Customer Phone', true, 15],
                    ['model', 'Model', false, 150],
                    ['variant', 'Variant', false, 150],
                    ['sc_code', 'Sales Consultant Code', false, 200],
                ] as [$field, $label, $required, $max])
                    <div class="col-md-4">
                        <label for="td-{{ $field }}" class="form-label">{{ $label }} @if ($required)<span class="text-danger">*</span>@endif</label>
                        <input id="td-{{ $field }}" type="text" name="{{ $field }}" maxlength="{{ $max }}"
                               class="form-control @error($field) is-invalid @enderror"
                               value="{{ old($field, $e?->{$field}) }}" @if ($required) required @endif>
                        @error($field)<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                @endforeach
                <div class="col-md-4">
                    <label for="td-stage" class="form-label">Stage <span class="text-danger">*</span></label>
                    <x-ui.select name="stage" id="td-stage" :options="array_combine($stages, $stages)" :selected="old('stage', $e?->stage)" placeholder="Select Stage" required />
                    @error('stage')<div class="text-danger small">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header"><h3 class="card-title">Timings</h3></div>
        <div class="card-body">
            <div class="row g-3">
                @foreach ([
                    'scheduled_td_start_time' => 'Scheduled Start',
                    'scheduled_td_end_time' => 'Scheduled End',
                    'actual_td_start_time' => 'Actual Start',
                    'actual_td_end_time' => 'Actual End',
                ] as $field => $label)
                    <div class="col-md-3">
                        <label for="td-{{ $field }}" class="form-label">{{ $label }}</label>
                        <x-ui.date :name="$field" :id="'td-'.$field" :value="$e?->{$field}" time />
                        @error($field)<div class="text-danger small">{{ $message }}</div>@enderror
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <div class="d-flex gap-2">
        <button type="submit" class="btn btn-success"><i class="la la-save me-1" aria-hidden="true"></i> {{ $e ? 'Update' : 'Schedule' }}</button>
        <a href="{{ route('sales.test-drive.index') }}" class="btn btn-secondary">Cancel</a>
    </div>
</form>
@endsection
