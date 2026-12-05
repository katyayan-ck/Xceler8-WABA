@extends(backpack_view('blank'))

@section('title', $title ?? 'Department Form')

@section('content')
<div class="container-fluid">
    <x-ui.page-header :title="isset($department) ? 'Edit Department Information' : 'Add New Department'" pretitle="Organisation · Departments" :pretitle-url="route('org.department.index')" />
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header"><h3 class="card-title">Details</h3></div>
                <div class="card-body">
                    @if ($errors->any())
                        <div class="alert alert-danger">
                            <ul class="mb-0">
                                <?php foreach ($errors->all() as $error): ?>
                                    <li>{{ $error }}</li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    @endif

                    <form method="POST" action="{{ isset($department) ? backpack_url('org/department/' . $department->id) : backpack_url('org/department') }}" enctype="multipart/form-data">
                        @csrf
                        @if(isset($department))
                            @method('PUT')
                        @endif

                        <div class="row">

                            {{-- CODE --}}
                            <div class="col-md-3 mb-3">
                                <label for="dept-code">
                                    Department Code
                                    @if(!isset($department)) <span class="text-danger">*</span> @endif
                                </label>
                                
                                @if(isset($department))
                                    <!-- Visually disabled field for the user -->
                                    <input type="text" id="dept-code" class="form-control" value="{{ $department->code }}" readonly disabled>
                                    <!-- Hidden field to safely pass validation -->
                                    <input type="hidden" name="code" value="{{ $department->code }}">
                                    <div class="form-text">Code cannot be changed after creation.</div>
                                @else
                                    <input type="text" id="dept-code" name="code" class="form-control" value="{{ old('code') }}" maxlength="10" minlength="3" required>
                                    <div id="codeError" class="text-danger mt-1"></div>
                                @endif
                            </div>

                            {{-- NAME --}}
                            <div class="col-md-3 mb-3">
                                <label for="f-name">Department Name <span class="text-danger">*</span></label>
                                <input id="f-name" type="text" name="name" class="form-control" value="{{ old('name', $department->name ?? '') }}" required>
                            </div>

                            {{-- DESCRIPTION --}}
                            <div class="col-md-6 mb-3">
                                <label for="f-description">Description</label>
                                <textarea id="f-description" name="description" class="form-control" rows="3">{{ old('description', $department->description ?? '') }}</textarea>
                            </div>

                            {{-- ACTIVE --}}
                            <div class="col-md-3 mb-3">
                                <label class="form-label" for="departmentStatus">Is Active?</label>
                                <div class="form-check form-switch">
                                    <input type="hidden" name="is_active" value="0">
                                    <input type="checkbox" id="departmentStatus" name="is_active" value="1" class="form-check-input" 
                                        {{ old('is_active', $department->is_active ?? true) ? 'checked' : '' }}>
                                </div>
                            </div>
                        </div>

                        @include('admin.org.partials.media-fields', ['imageCollection' => 'department_image', 'model' => $department ?? null])

                        <div class="mt-4">
                            <button type="submit" class="btn btn-success btn-lg px-5">
                                <i class="la la-save"></i> 
                                {{ isset($department) ? 'Update Department' : 'Create Department' }}
                            </button>
                            <a href="{{ backpack_url('org/department') }}" class="btn btn-secondary btn-lg">Cancel</a>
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

        let value = this.value.trim();

        if (value.length > 0 && value.length < 3) {
            $('#codeError').text('Code must be at least 3 characters');
        } else {
            $('#codeError').text('');
        }
    });

    $('form').on('submit', function (e) {
        let codeInput = $('input[name="code"]');
        
        if (codeInput.length > 0 && !codeInput.prop('disabled')) {
            const code = codeInput.val().trim();

            if (code.length < 3) {
                e.preventDefault();
                $('#codeError').text('Code must be at least 3 characters');
                Swal.fire({
                    icon: 'error',
                    title: 'Validation Error',
                    text: 'Department Code must be at least 3 characters.'
                });
                return false;
            }
        }
    });
</script>
@endpush