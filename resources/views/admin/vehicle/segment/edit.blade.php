@extends(backpack_view('blank'))

@section('title', $title)

{{-- Owner 16-11 (DEC-270): edit a segment's WhatsApp number IDs. Code, name and status come from the main app and are read-only here. --}}
@section('content')
<div class="container-fluid">
    <x-ui.page-header title="Edit Segment WhatsApp IDs" pretitle="Vehicle · Segments" :pretitle-url="route('vehicle.segment.index')" />
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header"><h3 class="card-title">{{ $segment->name }} ({{ $segment->code }})</h3></div>
                <div class="card-body">
                    @if ($errors->any())
                        <div class="alert alert-danger py-2">{{ $errors->first() }}</div>
                    @endif

                    <form method="POST" action="{{ backpack_url('vehicle/segment/'.$segment->id) }}">
                        @csrf
                        @method('PUT')

                        <div class="row">
                            <div class="col-md-3 mb-3">
                                <div class="form-label fw-bold">Segment Code</div>
                                <div class="text-body-secondary">{{ $segment->code }}</div>
                            </div>
                            <div class="col-md-3 mb-3">
                                <div class="form-label fw-bold">Segment Name</div>
                                <div class="text-body-secondary">{{ $segment->name }}</div>
                            </div>
                            <div class="col-md-3 mb-3">
                                <div class="form-label fw-bold">Status</div>
                                <div class="text-body-secondary">{{ $segment->is_active ? 'Active' : 'Inactive' }}</div>
                            </div>

                            @include('admin.vehicle.segment._waba_fields', ['segment' => $segment])
                        </div>

                        <div class="mt-4">
                            <button type="submit" class="btn btn-success px-5"><i class="la la-save"></i> Save</button>
                            <a href="{{ backpack_url('vehicle/segment') }}" class="btn btn-secondary">Cancel</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
