@extends(backpack_view('blank'))

@section('title', $title ?? 'Division Form')

@section('content')
<div class="container-fluid">
    <x-ui.page-header :title="isset($division) ? 'Edit Division Information' : 'Add New Division'" pretitle="Organisation · Divisions" :pretitle-url="route('org.division.index')" />
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header"><h3 class="card-title">Details</h3></div>
                <div class="card-body">
                    @if ($errors->any())
                        <div class="alert alert-danger">
                            <ul class="mb-0">
                                <?php foreach ($errors->all() as$error): ?>
                                    <li>{{ $error }}</li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    @endif

                    <form method="POST" action="{{ isset($division) ? backpack_url('org/division/' . $division->id) : backpack_url('org/division') }}" enctype="multipart/form-data">
                        @csrf
                        @if(isset($division))
                            @method('PUT')
                        @endif

                        <div class="row">

                            {{-- DEPARTMENT --}}
                            <div class="col-md-4 mb-3">
                                <label for="f-dept_code">Department <span class="text-danger">*</span></label>
                                <select id="f-dept_code" name="dept_code" class="form-control form-select" required>
                                    <option value="">-- Select Department --</option>
                                    <?php foreach($departments as$department): ?>
                                        <option value="{{ $department->code }}" {{ old('dept_code', $division->dept_code ?? '') == $department->code ? 'selected' : '' }}>
                                            {{ $department->name }} ({{$department->code }})
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            {{-- CODE --}}
                            <div class="col-md-4 mb-3">
                                <label for="divn-code">
                                    Division Code
                                    @if(!isset($division)) <span class="text-danger">*</span> @endif
                                </label>
                                
                                @if(isset($division))
                                    <!-- Visually disabled field for the user -->
                                    <input type="text" id="divn-code" class="form-control" value="{{ $division->code }}" readonly disabled>
                                    <!-- Hidden field to safely pass validation -->
                                    <input type="hidden" name="code" value="{{ $division->code }}">
                                    <div class="form-text">Code cannot be changed after creation.</div>
                                @else
                                    <input type="text" id="divn-code" name="code" class="form-control" value="{{ old('code') }}" maxlength="10" minlength="3" required>
                                    <div id="codeError" class="text-danger mt-1"></div>
                                @endif
                            </div>

                            {{-- NAME --}}
                            <div class="col-md-4 mb-3">
                                <label for="f-name">Division Name <span class="text-danger">*</span></label>
                                <input id="f-name" type="text" name="name" class="form-control" value="{{ old('name', $division->name ?? '') }}" required>
                            </div>

                            {{-- DESCRIPTION --}}
                            <div class="col-md-8 mb-3">
                                <label for="f-description">Description</label>
                                <textarea id="f-description" name="description" class="form-control" rows="1">{{ old('description', $division->description ?? '') }}</textarea>
                            </div>

                            {{-- ACTIVE --}}
                            @php
                                $oldDeptCode = old('dept_code',$division->dept_code ?? '');
                                $selectedDepartment =$departments->firstWhere('code', $oldDeptCode);$isDepartmentInactive = $selectedDepartment && !$selectedDepartment->is_active;
                            @endphp

                            <div class="col-md-4 mb-3">
                                <label class="form-label" for="divisionStatus">Is Active?</label>
                                <div class="form-check form-switch">
                                    <input type="hidden" name="is_active" value="0">
                                    <input type="checkbox" id="divisionStatus" name="is_active" value="1" class="form-check-input" 
                                        {{ old('is_active', $division->is_active ?? true) ? 'checked' : '' }}
                                        {{ $isDepartmentInactive ? 'disabled' : '' }}>
                                </div>
                                @if($isDepartmentInactive)
                                    <small class="text-danger">
                                        This Division is locked because its Department is inactive.
                                    </small>
                                @endif
                            </div>

                        </div>

                        @include('admin.org.partials.media-fields', ['imageCollection' => 'division_image', 'model' => $division ?? null])

                        <div class="mt-4">
                            <button type="submit" class="btn btn-success btn-lg px-5">
                                <i class="la la-save"></i> 
                                {{ isset($division) ? 'Update Division' : 'Create Division' }}
                            </button>
                            <a href="{{ backpack_url('org/division') }}" class="btn btn-secondary btn-lg">Cancel</a>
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
    $('input[name="code"]').on('input', function () {
        this.value = this.value
            .replace(/[^A-Za-z0-9]/g, '')
            .toUpperCase()
            .slice(0, 10);

        let code = this.value.trim();
        let error = $('#codeError');

        if(code.length > 0 && code.length < 3){
            error.text('Division Code must be at least 3 characters.');
        } else {
            error.text('');
        }
    });

    $('form').on('submit', function (e) {
        let codeInput = $('input[name="code"]');
        
        if (codeInput.length > 0 && !codeInput.prop('disabled')) {
            const code = codeInput.val().trim();

            if (code.length < 3) {
                e.preventDefault();
                Swal.fire({
                    icon: 'error',
                    title: 'Validation Error',
                    text: 'Code must be at least 3 characters.'
                });
                return false;
            }
        }
    });
</script>

@if($isDepartmentInactive)
<script>
    window.addEventListener('load', function () {
        Swal.fire({
            icon: 'warning',
            title: 'Division Locked',
            html: `
                <p>
                    This Division cannot be activated because its
                    parent Department is inactive.
                </p>
            `,
            confirmButtonText: 'OK'
        });
    });
</script>
@endif
@endpush