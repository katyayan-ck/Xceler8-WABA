@extends(backpack_view('blank'))

@section('title', 'Add New Person Contact')

@section('content')
<div class="container-fluid">
    <x-ui.page-header title="Add New Person Contact" pretitle="Organisation · Person contacts" :pretitle-url="route('org.person-contact.index')" />
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header"><h3 class="card-title">Details</h3></div>
                <div class="card-body">

                    <form id="contactForm" method="POST" action="{{ backpack_url('org/person-contact') }}">
                        @csrf

                        <div class="row">
                            <div class="col-md-3 mb-3">
                                <label for="f-person_code">Person <span class="text-danger">*</span></label>
                                <select id="f-person_code" name="person_code" class="form-control form-select" required>
                                    <option value="">Select Person</option>
                                    @foreach($persons as $p)
                                    <option value="{{ $p->person_code }}" {{ old('person_code')==$p->person_code ?
                                        'selected' : '' }}>
                                        {{ $p->full_name ?? trim($p->first_name.' '.$p->last_name) }}
                                        ({{ $p->person_code }})
                                    </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-md-3 mb-3">
                                <label for="data_type">Contact Type <span class="text-danger">*</span></label>
                                <select name="data_type" id="data_type" class="form-control form-select" required>
                                    <option value="">Select Type</option>

                                    <option value="Mobile" {{ old('data_type')=='Mobile' ? 'selected' : '' }}>
                                        Mobile
                                    </option>

                                    <option value="Email" {{ old('data_type')=='Email' ? 'selected' : '' }}>
                                        Email
                                    </option>

                                    <option value="Landline" {{ old('data_type')=='Landline' ? 'selected' : '' }}>
                                        Landline
                                    </option>

                                    <option value="Fax" {{ old('data_type')=='Fax' ? 'selected' : '' }}>
                                        Fax
                                    </option>
                                </select>
                            </div>

                            {{-- Contact Type --}}
                            <div class="col-md-3 mb-3">
                                <label for="contact_type">Contact Category <span class="text-danger">*</span></label>
                                <select name="contact_type" id="contact_type" class="form-control form-select" required>
                                    <option value="">Select Category</option>
                                    <option value="Primary" {{ old('contact_type')=='Primary' ? 'selected' : '' }}>
                                        Primary</option>
                                    <option value="Alternate" {{ old('contact_type')=='Alternate' ? 'selected' : '' }}>
                                        Alternate</option>
                                    <option value="Office" {{ old('contact_type')=='Office' ? 'selected' : '' }}>Office
                                    </option>
                                    <option value="Home" {{ old('contact_type')=='Home' ? 'selected' : '' }}>Home
                                    </option>
                                    <option value="Emergency" {{ old('contact_type')=='Emergency' ? 'selected' : '' }}>
                                        Emergency</option>
                                </select>
                            </div>

                            <div class="col-md-3 mb-3">
                                <label for="contact_detail">Contact Detail <span class="text-danger">*</span></label>
                                <input type="text" name="contact_detail" id="contact_detail" class="form-control"
                                    value="{{ old('contact_detail') }}" required>
                            </div>
                        </div>

                        <div class="mt-4">
                            <button type="submit" class="btn btn-success btn-lg px-5">
                                <i class="la la-save"></i> Create Contact
                            </button>
                            <a href="{{ backpack_url('org/person-contact') }}" class="btn btn-secondary btn-lg">Cancel</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection