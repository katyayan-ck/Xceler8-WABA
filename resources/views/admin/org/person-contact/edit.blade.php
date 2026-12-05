@extends(backpack_view('blank'))

@section('title', 'Edit Person Contact')

@section('content')
<div class="container-fluid">
    <x-ui.page-header title="Edit Person Contact" pretitle="Organisation · Person contacts" :pretitle-url="route('org.person-contact.index')" />
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header"><h3 class="card-title">Details</h3></div>
                <div class="card-body">

                    <form method="POST" action="{{ backpack_url('org/person-contact/' . $contact->id) }}">
                        @csrf
                        @method('PUT')

                        <div class="row">

                            <div class="col-md-3 mb-3">
                                <label for="f-person_code">Person <span class="text-danger">*</span></label>
                                <select id="f-person_code" name="person_code" class="form-control form-select" required>
                                    @foreach($persons as $p)
                                    <option value="{{ $p->person_code }}" {{ old('person_code', $contact->person_code)
                                        == $p->person_code ? 'selected' : '' }}>
                                        {{ trim($p->first_name.' '.$p->last_name) }}
                                        ({{ $p->person_code }})
                                    </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-md-3 mb-3">
                                <label for="f-data_type">Contact Type <span class="text-danger">*</span></label>
                                <select id="f-data_type" name="data_type" class="form-control form-select" required>
                                    <option value="Mobile" {{ old('data_type', $contact->data_type) == 'Mobile' ?
                                        'selected' : '' }}>Mobile</option>
                                    <option value="Email" {{ old('data_type', $contact->data_type) == 'Email' ?
                                        'selected' : '' }}>Email</option>
                                    <option value="Landline" {{ old('data_type', $contact->data_type) == 'Landline' ?
                                        'selected' : '' }}>Landline</option>
                                    <option value="Fax" {{ old('data_type', $contact->data_type) == 'Fax' ? 'selected' :
                                        '' }}>Fax</option>
                                </select>
                            </div>

                            <div class="col-md-3 mb-3">
                                <label for="f-contact_type">Contact Category <span class="text-danger">*</span></label>
                                <select id="f-contact_type" name="contact_type" class="form-control form-select" required>
                                    <option value="Primary" {{ old('contact_type', $contact->contact_type) == 'Primary'
                                        ? 'selected' : '' }}>Primary</option>
                                    <option value="Alternate" {{ old('contact_type', $contact->contact_type) ==
                                        'Alternate' ? 'selected' : '' }}>Alternate</option>
                                    <option value="Office" {{ old('contact_type', $contact->contact_type) == 'Office' ?
                                        'selected' : '' }}>Office</option>
                                    <option value="Home" {{ old('contact_type', $contact->contact_type) == 'Home' ?
                                        'selected' : '' }}>Home</option>
                                    <option value="Emergency" {{ old('contact_type', $contact->contact_type) ==
                                        'Emergency' ? 'selected' : '' }}>Emergency</option>
                                </select>
                            </div>

                            <div class="col-md-3 mb-3">
                                <label for="f-contact_detail">Contact Detail <span class="text-danger">*</span></label>
                                <input id="f-contact_detail" type="text" name="contact_detail" class="form-control"
                                    value="{{ old('contact_detail', $contact->contact_detail) }}" required>
                            </div>



                        </div>

                        <div class="mt-4">
                            <button type="submit" class="btn btn-success btn-lg px-5">
                                <i class="la la-save"></i> Update Contact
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
@push('after_scripts')
<script>
    function toggleRequiredFields() {
        const type = document.getElementById('type').value;
        const mobileInput = document.getElementById('mobile');
        const emailInput = document.getElementById('email');
        const mobileStar = document.getElementById('mobile_star');
        const emailStar = document.getElementById('email_star');

        if (type === 'mobile') {
            mobileInput.required = true;
            emailInput.required = false;
            mobileStar.style.display = 'inline';
            emailStar.style.display = 'none';
        } else if (type === 'email') {
            mobileInput.required = false;
            emailInput.required = true;
            mobileStar.style.display = 'none';
            emailStar.style.display = 'inline';
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        const typeSelect = document.getElementById('type');
        typeSelect.addEventListener('change', toggleRequiredFields);
        toggleRequiredFields();
    });
</script>
@endpush