@extends(backpack_view('blank'))

@section('title', 'Edit Person - ' . ($person->display_name ?: $person->full_name))

@section('content')
<div class="container-fluid">
    <x-ui.page-header :title="$person->display_name ?: $person->full_name" pretitle="Organisation · People" :pretitle-url="route('org.person.index')">
        <span class="badge bg-secondary-lt fs-5">{{ $person->person_code }}</span>
    </x-ui.page-header>
    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- ═══════════════════════ CORE INFO + MEDIA ═══════════════════════ --}}
    <div class="card">
        <div class="card-header"><h3 class="card-title">Details</h3></div>
        <div class="card-body">
            <form method="POST" action="{{ backpack_url('org/person/' . $person->id) }}" enctype="multipart/form-data">
                @csrf
                @method('PUT')

                <div class="row">
                    <div class="col-md-3 mb-3">
                        <label for="person-code">Person Code</label>
                        <input type="text" id="person-code" class="form-control" value="{{ $person->person_code }}" readonly disabled>
                        <div class="form-text">Immutable — derived once from Aadhaar/PAN at creation.</div>
                    </div>

                    <div class="col-md-3 mb-3">
                        <label for="f-display_name">Name <span class="text-danger">*</span></label>
                        <input id="f-display_name" type="text" name="display_name" class="form-control"
                            value="{{ old('display_name', $person->display_name) }}" required>
                    </div>

                    <div class="col-md-2 mb-3">
                        <label for="f-entity_type">Entity Type</label>
                        <select id="f-entity_type" name="entity_type" class="form-control form-select">
                            <option value="individual" {{ old('entity_type', $person->entity_type) == 'individual' ? 'selected' : '' }}>Individual</option>
                            <option value="legal_entity" {{ old('entity_type', $person->entity_type) == 'legal_entity' ? 'selected' : '' }}>Legal Entity</option>
                        </select>
                    </div>

                    <div class="col-md-2 mb-3">
                        <label for="f-salutation">Salutation</label>
                        <select id="f-salutation" name="salutation" class="form-control form-select">
                            <option value="">Select</option>
                            @foreach (['Mr', 'Mrs', 'Ms', 'Dr'] as $sal)
                                <option value="{{ $sal }}" {{ old('salutation', $person->salutation) == $sal ? 'selected' : '' }}>{{ $sal }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-2 mb-3">
                        <label for="f-gender">Gender</label>
                        <select id="f-gender" name="gender" class="form-control form-select">
                            <option value="">Select</option>
                            @foreach (['Male', 'Female', 'Other', 'Prefer not to say'] as $g)
                                <option value="{{ $g }}" {{ old('gender', $person->gender) == $g ? 'selected' : '' }}>{{ $g }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-3 mb-3">
                        <label for="f-first_name">First Name</label>
                        <input id="f-first_name" type="text" name="first_name" class="form-control" value="{{ old('first_name', $person->first_name) }}">
                    </div>
                    <div class="col-md-3 mb-3">
                        <label for="f-middle_name">Middle Name</label>
                        <input id="f-middle_name" type="text" name="middle_name" class="form-control" value="{{ old('middle_name', $person->middle_name) }}">
                    </div>
                    <div class="col-md-3 mb-3">
                        <label for="f-last_name">Last Name</label>
                        <input id="f-last_name" type="text" name="last_name" class="form-control" value="{{ old('last_name', $person->last_name) }}">
                    </div>
                    <div class="col-md-3 mb-3">
                        <label for="dob">D.O.B.</label>
                        <x-ui.date name="dob" id="dob" :value="old('dob', $person->dob)" />
                    </div>

                    <div class="col-md-3 mb-3">
                        <label for="f-marital_status">Marital Status</label>
                        <select id="f-marital_status" name="marital_status" class="form-control form-select">
                            <option value="">Select</option>
                            @foreach (['Single', 'Married', 'Divorced', 'Widowed'] as $ms)
                                <option value="{{ $ms }}" {{ old('marital_status', $person->marital_status) == $ms ? 'selected' : '' }}>{{ $ms }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3 mb-3">
                        <label for="f-spouse_name">Spouse Name</label>
                        <input id="f-spouse_name" type="text" name="spouse_name" class="form-control" value="{{ old('spouse_name', $person->spouse_name) }}">
                    </div>
                    <div class="col-md-3 mb-3">
                        <label for="f-occupation">Occupation</label>
                        <input id="f-occupation" type="text" name="occupation" class="form-control" value="{{ old('occupation', $person->occupation) }}">
                    </div>

                    <div class="col-md-3 mb-3">
                        <label for="f-aadhaar_no">Aadhaar No.</label>
                        <input id="f-aadhaar_no" type="text" name="aadhaar_no" class="form-control" value="{{ old('aadhaar_no', $person->aadhaar_no) }}" maxlength="12">
                    </div>
                    <div class="col-md-3 mb-3">
                        <label for="f-pan_no">PAN No.</label>
                        <input id="f-pan_no" type="text" name="pan_no" class="form-control" value="{{ old('pan_no', $person->pan_no) }}" maxlength="10">
                    </div>
                    <div class="col-md-3 mb-3">
                        <label for="f-tan_no">TAN No.</label>
                        <input id="f-tan_no" type="text" name="tan_no" class="form-control" value="{{ old('tan_no', $person->tan_no) }}" maxlength="15">
                    </div>
                    <div class="col-md-3 mb-3">
                        <label for="f-gst_no">GST No.</label>
                        <input id="f-gst_no" type="text" name="gst_no" class="form-control" value="{{ old('gst_no', $person->gst_no) }}" maxlength="20">
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="person-profile-photo">Profile Photo</label>
                        @if ($person->getFirstMediaUrl('profile_photos'))
                            <div class="mb-2 d-flex align-items-center gap-3">
                                <img src="{{ $person->getFirstMediaUrl('profile_photos') }}" class="border xl-thumb-70 rounded-circle" alt="Profile photo">
                                <div class="form-check">
                                    <input type="checkbox" name="remove_profile_photo" value="1" class="form-check-input" id="remove_profile_photo">
                                    <label class="form-check-label text-danger" for="remove_profile_photo">Remove current photo</label>
                                </div>
                            </div>
                        @endif
                        <x-ui.upload name="profile_photo" id="person-profile-photo" accept="image/jpeg,image/png" />
                    </div>

                    <div class="col-md-6 mb-3">
                        <label for="person-identity-documents">Identity Documents</label>
                        @if ($person->getMedia('identity_documents')->isNotEmpty())
                            <div class="mb-2">
                                @foreach ($person->getMedia('identity_documents') as $doc)
                                    <div class="d-flex align-items-center justify-content-between border rounded px-2 py-1 mb-1">
                                        <a href="{{ $doc->getUrl() }}" target="_blank" class="text-truncate xl-mw-70">
                                            <i class="la la-file"></i> {{ $doc->file_name }}
                                        </a>
                                        <div class="form-check mb-0">
                                            <input type="checkbox" name="remove_identity_documents[]" value="{{ $doc->id }}" class="form-check-input" id="remove_doc_{{ $doc->id }}">
                                            <label class="form-check-label text-danger small" for="remove_doc_{{ $doc->id }}">Remove</label>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                        <x-ui.upload name="identity_documents[]" id="person-identity-documents" multiple accept=".pdf,image/jpeg,image/png" />
                    </div>
                </div>

                <button type="submit" class="btn btn-success px-5">
                    <i class="la la-save"></i> Save Person Info
                </button>
            </form>
        </div>
    </div>

    {{-- ═══════════════════════ CONTACTS ═══════════════════════ --}}
    <div class="card" id="contacts">
        <div class="card-header text-body">
            <h2 class="mb-0">Contacts</h2>
        </div>
        <div class="card-body">
            @forelse ($person->contacts as $contact)
                <div class="xl-row-card {{ $contact->contact_type === 'Primary' ? 'is-primary' : '' }}">
                    <div class="d-flex align-items-center gap-3">
                        <span class="badge text-bg-{{ $contact->data_type === 'Mobile' ? 'success' : 'info' }}">{{ $contact->data_type }}</span>
                        <span class="badge text-bg-surface-secondary border">{{ $contact->contact_type }}</span>
                        <strong>{{ $contact->contact_detail }}</strong>
                    </div>
                    <div class="xl-row-card-actions">
                        @if ($contact->contact_type !== 'Primary')
                            <form method="POST" action="{{ backpack_url('org/person/' . $person->id . '/contacts/' . $contact->id . '/primary') }}" class="d-inline">
                                @csrf
                                <x-ui.row-action action="make_primary" type="submit" />
                            </form>
                        @endif
                        <form method="POST" action="{{ backpack_url('org/person/' . $person->id . '/contacts/' . $contact->id) }}" class="d-inline" onsubmit="return confirm('Remove this contact?');">
                            @csrf
                            @method('DELETE')
                            <x-ui.row-action action="delete" type="submit" />
                        </form>
                    </div>

                    <details class="xl-row-card-edit">
                        <summary class="small text-muted cursor-pointer">Edit fields</summary>
                        <form method="POST" action="{{ backpack_url('org/person/' . $person->id . '/contacts/' . $contact->id) }}" class="mt-2">
                            @csrf
                            @method('PUT')
                            <div class="row">
                                <div class="col-md-4 mb-2">
                                    <select name="data_type" class="form-control form-select form-select-sm">
                                        @foreach (\App\Models\Admin\PersonContact::DATA_TYPES as $dt)
                                            <option value="{{ $dt }}" {{ $contact->data_type === $dt ? 'selected' : '' }}>{{ $dt }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-4 mb-2">
                                    <select name="contact_type" class="form-control form-select form-select-sm">
                                        @foreach (\App\Models\Admin\PersonContact::CONTACT_TYPES as $ct)
                                            <option value="{{ $ct }}" {{ $contact->contact_type === $ct ? 'selected' : '' }}>{{ $ct }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-4 mb-2">
                                    <input type="text" name="contact_detail" class="form-control form-control-sm" value="{{ $contact->contact_detail }}" required>
                                </div>
                            </div>
                            <button type="submit" class="btn btn-sm btn-primary">Save</button>
                        </form>
                    </details>
                </div>
            @empty
                <p class="text-muted">No contacts yet.</p>
            @endforelse

            <details class="mt-2">
                <summary class="btn btn-sm btn-outline-success cursor-pointer d-inline-block">
                    <i class="la la-plus"></i> Add Contact
                </summary>
                <form method="POST" action="{{ backpack_url('org/person/' . $person->id . '/contacts') }}" class="mt-3">
                    @csrf
                    <div class="row">
                        <div class="col-md-4 mb-2">
                            <label for="f-data_type" class="small">Type</label>
                            <select id="f-data_type" name="data_type" class="form-control form-select form-select-sm">
                                @foreach (\App\Models\Admin\PersonContact::DATA_TYPES as $dt)
                                    <option value="{{ $dt }}">{{ $dt }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4 mb-2">
                            <label for="f-contact_type" class="small">Contact Type</label>
                            <select id="f-contact_type" name="contact_type" class="form-control form-select form-select-sm">
                                @foreach (\App\Models\Admin\PersonContact::CONTACT_TYPES as $ct)
                                    <option value="{{ $ct }}">{{ $ct }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4 mb-2">
                            <label for="f-contact_detail" class="small">Detail</label>
                            <input id="f-contact_detail" type="text" name="contact_detail" class="form-control form-control-sm" required>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-sm btn-success">Add</button>
                </form>
            </details>
        </div>
    </div>

    {{-- ═══════════════════════ ADDRESSES ═══════════════════════ --}}
    <div class="card" id="addresses">
        <div class="card-header text-body">
            <h2 class="mb-0">Addresses</h2>
        </div>
        <div class="card-body">
            @php $usedAddressTypes = $person->addresses->pluck('address_type')->all(); @endphp

            @foreach ($person->addresses as $address)
                <div class="xl-row-card {{ $address->address_type === 'Primary' ? 'is-primary' : '' }}">
                    <div>
                        <span class="badge text-bg-{{ $address->address_type === 'Primary' ? 'primary' : 'light border' }}">{{ $address->address_type }}</span>
                        <span class="ms-2">{{ $address->full_address ?: '—' }}</span>
                    </div>
                    <div class="xl-row-card-actions">
                        @if ($address->address_type !== 'Primary')
                            <form method="POST" action="{{ backpack_url('org/person/' . $person->id . '/addresses/' . $address->id . '/primary') }}" class="d-inline">
                                @csrf
                                <x-ui.row-action action="make_primary" type="submit" />
                            </form>
                        @endif
                        <form method="POST" action="{{ backpack_url('org/person/' . $person->id . '/addresses/' . $address->id) }}" class="d-inline" onsubmit="return confirm('Remove this address?');">
                            @csrf
                            @method('DELETE')
                            <x-ui.row-action action="delete" type="submit" />
                        </form>
                    </div>

                    <details class="xl-row-card-edit">
                        <summary class="small text-muted cursor-pointer">Edit fields</summary>
                        <form method="POST" action="{{ backpack_url('org/person/' . $person->id . '/addresses/' . $address->id) }}" class="mt-2">
                            @csrf
                            @method('PUT')
                            @include('admin.org.person.partials.address-fields', ['address' => $address, 'types' => \App\Models\Admin\PersonAddress::ADDRESS_TYPES])
                            <button type="submit" class="btn btn-sm btn-primary mt-2">Save</button>
                        </form>
                    </details>
                </div>
            @endforeach

            @php $unusedAddressTypes = array_diff(\App\Models\Admin\PersonAddress::ADDRESS_TYPES, $usedAddressTypes); @endphp
            @if (count($unusedAddressTypes))
                <details class="mt-2">
                    <summary class="btn btn-sm btn-outline-success cursor-pointer d-inline-block">
                        <i class="la la-plus"></i> Add Address
                    </summary>
                    <form method="POST" action="{{ backpack_url('org/person/' . $person->id . '/addresses') }}" class="mt-3">
                        @csrf
                        @include('admin.org.person.partials.address-fields', ['address' => null, 'types' => $unusedAddressTypes])
                        <button type="submit" class="btn btn-sm btn-success mt-2">Add</button>
                    </form>
                </details>
            @endif
        </div>
    </div>

    {{-- ═══════════════════════ BANKING ═══════════════════════ --}}
    <div class="card" id="banking">
        <div class="card-header text-body">
            <h2 class="mb-0">Banking</h2>
        </div>
        <div class="card-body">
            @php $usedAccountTypes = $person->bankingDetails->pluck('account_type')->all(); @endphp

            @foreach ($person->bankingDetails as $bank)
                <div class="xl-row-card {{ $bank->account_type === 'Primary' ? 'is-primary' : '' }}">
                    <div>
                        <span class="badge text-bg-{{ $bank->account_type === 'Primary' ? 'primary' : 'light border' }}">{{ $bank->account_type }}</span>
                        <span class="ms-2">{{ $bank->bank_name }} — {{ $bank->masked_account }} ({{ $bank->account_nature }})</span>
                        @if ($bank->is_verified)
                            <span class="badge text-bg-success ms-1">Verified</span>
                        @endif
                    </div>
                    <div class="xl-row-card-actions">
                        @if ($bank->account_type !== 'Primary')
                            <form method="POST" action="{{ backpack_url('org/person/' . $person->id . '/banking/' . $bank->id . '/primary') }}" class="d-inline">
                                @csrf
                                <x-ui.row-action action="make_primary" type="submit" />
                            </form>
                        @endif
                        <form method="POST" action="{{ backpack_url('org/person/' . $person->id . '/banking/' . $bank->id) }}" class="d-inline" onsubmit="return confirm('Remove this bank account?');">
                            @csrf
                            @method('DELETE')
                            <x-ui.row-action action="delete" type="submit" />
                        </form>
                    </div>

                    <details class="xl-row-card-edit">
                        <summary class="small text-muted cursor-pointer">Edit fields</summary>
                        <form method="POST" action="{{ backpack_url('org/person/' . $person->id . '/banking/' . $bank->id) }}" class="mt-2">
                            @csrf
                            @method('PUT')
                            @include('admin.org.person.partials.banking-fields', ['bank' => $bank, 'types' => \App\Models\Admin\PersonBankingDetail::ACCOUNT_TYPES])
                            <button type="submit" class="btn btn-sm btn-primary mt-2">Save</button>
                        </form>
                    </details>
                </div>
            @endforeach

            @php $unusedAccountTypes = array_diff(\App\Models\Admin\PersonBankingDetail::ACCOUNT_TYPES, $usedAccountTypes); @endphp
            @if (count($unusedAccountTypes))
                <details class="mt-2">
                    <summary class="btn btn-sm btn-outline-success cursor-pointer d-inline-block">
                        <i class="la la-plus"></i> Add Bank Account
                    </summary>
                    <form method="POST" action="{{ backpack_url('org/person/' . $person->id . '/banking') }}" class="mt-3">
                        @csrf
                        @include('admin.org.person.partials.banking-fields', ['bank' => null, 'types' => $unusedAccountTypes])
                        <button type="submit" class="btn btn-sm btn-success mt-2">Add</button>
                    </form>
                </details>
            @endif
        </div>
    </div>

    <div class="mb-4">
        <a href="{{ backpack_url('org/person') }}" class="btn btn-secondary">Back to Persons</a>
    </div>
</div>
@endsection
