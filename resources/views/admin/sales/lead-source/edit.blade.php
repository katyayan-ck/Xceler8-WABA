@extends(backpack_view('blank'))

@section('title', 'Edit Lead Source - ' . $leadSource->name)

@section('content')
<div class="container-fluid">
    <x-ui.page-header title="Edit Lead Source Information" pretitle="Sales · Lead sources" :pretitle-url="route('sales.lead-source.index')" />
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header"><h3 class="card-title">Details</h3></div>
                <div class="card-body">

                    <form method="POST" action="{{ backpack_url('sales/lead-source/' . $leadSource->id) }}"
                        enctype="multipart/form-data">
                        @csrf
                        @method('PUT')

                        <div class="row">

                            <div class="col-md-3 mb-3">
                                <label for="f-code">Code </label>
                                <input id="f-code" type="text" name="code" class="form-control"
                                    value="{{ old('code', $leadSource->code) }}" minlength="2" maxlength="20" required>
                                <small class="text-muted">Unique code (e.g. WEBSITE, REFERRAL)</small>
                                <div id="codeError" class="text-danger mt-1"></div>
                            </div>

                            <div class="col-md-4 mb-3">
                                <label for="f-name">Source Name </label>
                                <input id="f-name" type="text" name="name" class="form-control"
                                    value="{{ old('name', $leadSource->name) }}" required>
                            </div>

                            <!-- <div class="col-md-3 mb-3">
                                <label for="f-sort_order">Sort Order</label>
                                <input id="f-sort_order" type="number" name="sort_order" class="form-control"
                                    value="{{ old('sort_order', $leadSource->sort_order) }}" min="0">
                                <small class="text-muted">Lower number = higher priority</small>
                            </div> -->

                            <div class="col-md-2 mb-3">
                                <label for="f-is_active" class="form-label">Is Active?</label>
                                <div class="form-check form-switch mt-2">
                                    <input type="hidden" name="is_active" value="0">
                                    <input id="f-is_active" type="checkbox" name="is_active" value="1" class="form-check-input" {{
                                        old('is_active', $leadSource->is_active) ? 'checked' : '' }}>
                                </div>
                            </div>

                            <div class="col-12 mb-3">
                                <label for="f-description">Description</label>
                                <textarea id="f-description" name="description" class="form-control"
                                    rows="4">{{ old('description', $leadSource->description) }}</textarea>
                            </div>

                        </div>

                        <div class="mt-4">
                            <button type="submit" class="btn btn-success btn-lg px-5">
                                <i class="la la-save"></i> Update Lead Source
                            </button>
                            <a href="{{ backpack_url('sales/lead-source') }}" class="btn btn-secondary btn-lg">Cancel</a>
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
    const codeInput = document.querySelector('input[name="code"]');
const codeError = document.getElementById('codeError');

codeInput.addEventListener('keyup', function () {

    let code = this.value.trim().toUpperCase();
    this.value = code;

    // Empty field
    if (code.length === 0) {
        codeError.innerHTML = '';
        codeInput.classList.remove('is-invalid');
        return;
    }

    // Less than 3 characters
    if (code.length < 3) {
        codeError.innerHTML = 'Code must be at least 3 characters';
        codeInput.classList.add('is-invalid');
        return;
    }

    // Hide length validation
    codeError.innerHTML = '';
    codeInput.classList.remove('is-invalid');

    // Check duplicate code
    fetch(`{{ route('sales.lead-source.check-code') }}?code=${encodeURIComponent(code)}`)
        .then(response => response.json())
        .then(data => {

            if (data.exists) {
                codeError.innerHTML = 'Code already exists.';
                codeInput.classList.add('is-invalid');
            } else {
                codeError.innerHTML = '';
                codeInput.classList.remove('is-invalid');
            }

        })
        .catch(() => {
            codeError.innerHTML = '';
        });

});
</script>
@endpush