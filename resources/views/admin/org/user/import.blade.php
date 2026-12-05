@extends(backpack_view('blank'))

@section('header')
@endsection

@section('content')
<x-ui.page-header title="Bulk import users" pretitle="Organisation · Users" :pretitle-url="route('org.user.index')">
        @if (backpack_user()->can('org.user.ex'))
            <a href="{{ route('org.user.export') }}" class="btn btn-primary btn-sm">
                <i class="la la-file-excel me-1"></i> Export users
            </a>
        @endif
        <a href="{{ route('org.user.bulk') }}" class="btn btn-outline-primary btn-sm">
            <i class="la la-table me-1"></i> Bulk edit on screen
        </a>
        <a href="{{ route('org.user.import.template') }}" class="btn btn-outline-primary btn-sm">
            <i class="la la-download me-1"></i> Download template
        </a>
        <a href="{{ backpack_url('org/user') }}" class="btn btn-outline-secondary btn-sm">
            <i class="la la-arrow-left me-1"></i> Back to users
        </a>
    
</x-ui.page-header>
<div class="row">
    <div class="col-12 col-xl-10">
        <div class="card">
            <div class="card-header"><h3 class="card-title">Workbook</h3></div>
            <div class="card-body">
                <p class="text-body-secondary mb-3">
                    Creates or updates the person, employee, login, designation role and scopes for each row of the
                    <strong>Users</strong> sheet, matched by <strong>Emp Code</strong> (re-importing the same file is safe).
                    Use <strong>Export users</strong> to edit existing users or <strong>Download template</strong> for new
                    ones: single values are dropdowns of master codes, and Primary Location / Division follow the row's
                    branch / department. Columns marked * are required for a new employee.
                </p>
                <p class="text-body-secondary mb-3">
                    Add-on, Vertical, Segment, Sub Segment and Models cells take comma-separated codes from the
                    <strong>Lists</strong> sheet, <code>ALL</code> or <code>NONE</code>: blank keeps what is stored and
                    <code>NONE</code> clears it. Every change is kept in the employee history. Files in the older
                    Users_Import / User_Scopes layout still import.
                </p>

                <form method="POST" action="{{ route('org.user.import.process') }}" enctype="multipart/form-data" class="row g-2 align-items-end">
                    @csrf
                    <div class="col-12 col-md-8">
                        <label for="file" class="form-label fw-semibold">Workbook (.xlsx / .xls, max 10 MB)</label>
                        <x-ui.upload name="file" id="file" accept=".xlsx,.xls" required :class="$errors->has('file') ? 'is-invalid' : ''" />
                        @error('file')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-12 col-md-4">
                        <button type="submit" class="btn btn-primary w-100" id="importButton">
                            <i class="la la-upload me-1"></i> Import
                        </button>
                    </div>
                </form>
            </div>
        </div>

        @if ($result)
            <div class="card mt-3">
                <div class="card-header">
                    <h3 class="card-title mb-0 fw-bold">Result</h3>
                </div>
                <div class="card-body">
                    @if ($result['error'])
                        <div class="alert alert-danger mb-3" role="alert">{{ $result['error'] }}</div>
                    @endif

                    @if ($result['summary'])
                    <div class="row g-2 mb-3">
                        @foreach (['created' => 'success', 'updated' => 'primary', 'skipped' => 'warning', 'failed' => 'danger'] as $key => $tone)
                            <div class="col-6 col-md-3">
                                <div class="border rounded p-2 text-center">
                                    <div class="text-body-secondary small text-capitalize">{{ $key }}</div>
                                    <div class="fs-3 fw-bold text-{{ $tone }}">{{ $result['summary'][$key] }}</div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    @endif

                    @if (count($result['issues']))
                        <h4 class="fw-semibold">Rows needing attention</h4>
                        <ul class="list-group list-group-flush small">
                            @foreach ($result['issues'] as $issue)
                                <li class="list-group-item px-0">{{ $issue }}</li>
                            @endforeach
                        </ul>
                    @elseif (! $result['error'])
                        <p class="text-success mb-0"><i class="la la-check-circle me-1"></i> All rows imported without issues.</p>
                    @endif
                </div>
            </div>
        @endif
    </div>
</div>
@endsection

@push('after_scripts')
<script>
    document.querySelector('form[enctype="multipart/form-data"]')?.addEventListener('submit', function () {
        const button = document.getElementById('importButton');
        button.disabled = true;
        button.innerHTML = '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span> Importing…';
    });
</script>
@endpush
