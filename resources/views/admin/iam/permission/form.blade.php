@extends(backpack_view('blank'))

@section('title', $title ?? 'Permission Form')

@section('content')

<div class="container-fluid">
    <x-ui.page-header :title="isset($permission) ? 'Edit Permission' : 'Add New Permission'" pretitle="Access control · Permissions" :pretitle-url="route('iam.permission.index')" />
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header"><h3 class="card-title">Details</h3></div>

                <div class="card-body">
                    <form method="POST" action="{{ isset($permission) ? backpack_url('iam/permission/' . $permission->id) : backpack_url('iam/permission') }}">
                        @csrf
                        @if(isset($permission))
                            @method('PUT')
                        @endif

                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label for="module_code">
                                    Module
                                    <span class="text-danger">*</span>
                                </label>
                                <select name="module_code" id="module_code" class="form-control form-select" required>
                                    <option value="">Select Module</option>
                                    @foreach($modules as $module)
                                        <option value="{{ $module->code }}" {{ old('module_code', $permission->module_code ?? '') == $module->code ? 'selected' : '' }}>
                                            {{ $module->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-md-4 mb-3">
                                <label for="process_code">
                                    Process
                                    <span class="text-danger">*</span>
                                </label>
                                <select name="process_code" id="process_code" class="form-control form-select" required>
                                    <option value="">Select Process</option>
                                    @foreach($processes as $process)
                                        <option value="{{ $process->code }}" {{ old('process_code', $permission->process_code ?? '') == $process->code ? 'selected' : '' }}>
                                            {{ $process->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-md-4 mb-3">
                                <label for="permission_suffix">
                                    Permission Suffix
                                    <span class="text-danger">*</span>
                                </label>
                                <input type="text" id="permission_suffix" class="form-control text-uppercase"
                                    value="{{ $suffix ?? '' }}" placeholder="CUSTOMER" required>
                            </div>

                            <div class="col-md-8 mb-3">
                                <label for="permission_preview">
                                    Permission Name
                                </label>
                                <input type="text" id="permission_preview" class="form-control bg-body-secondary" readonly
                                    value="{{ $permission->name ?? '' }}">
                                <input type="hidden" name="name" id="permission_name" value="{{ $permission->name ?? '' }}">
                            </div>

                            <div class="col-md-4 mb-3">
                                <label for="f-guard_name">
                                    Guard Name
                                </label>
                                @if(isset($permission))
                                    <select id="f-guard_name" name="guard_name" class="form-control form-select" required>
                                        <option value="web" {{ $permission->guard_name == 'web' ? 'selected' : '' }}>Web</option>
                                        <option value="api" {{ $permission->guard_name == 'api' ? 'selected' : '' }}>API</option>
                                    </select>
                                @else
                                    <input type="text" name="guard_name" class="form-control bg-body-secondary" value="web" readonly>
                                @endif
                            </div>

                            {{-- DEC-104: what the permission lets a user do — shown on hover on the Permission, Designation and User screens --}}
                            <div class="col-12 mb-3">
                                <label for="permission_description">Description</label>
                                <textarea name="description" id="permission_description" class="form-control" rows="2" maxlength="500"
                                    placeholder="Left blank, it is filled in from the module, process and activity">{{ old('description', $permission->description ?? '') }}</textarea>
                            </div>
                        </div>

                        <div class="mt-4">
                            <button type="submit" class="btn btn-success btn-lg px-5">
                                <i class="la la-save"></i>
                                {{ isset($permission) ? 'Update Permission' : 'Create Permission' }}
                            </button>
                            <a href="{{ backpack_url('iam/permission') }}" class="btn btn-secondary btn-lg">
                                Cancel
                            </a>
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
    $('#module_code').on('change', function () {
        let moduleCode = $(this).val();

        $('#process_code').html('<option value="">Loading...</option>');

        $.get("{{ backpack_url('iam/permission/processes') }}/" + moduleCode, function(response) {
            let options = '<option value="">Select Process</option>';
            response.forEach(function(item) {
                options += '<option value="' + item.code + '">' + item.name + '</option>';
            });

            $('#process_code').html(options);
            generatePermissionName();
        });
    });

    function generatePermissionName() {
        const moduleCode = $('#module_code').val();
        const processCode = $('#process_code').val();
        const suffix = $('#permission_suffix').val().trim().toUpperCase().replace(/[^A-Z0-9_]/g, '_');
        // DEC-104: {module}.{process}.{activity} lower-case; {MOD}_GEN → gen; standard activities shortened
        const short = { VIEW: 'vw', CREATE: 'cr', EDIT: 'ed', DELETE: 'dl', MANAGE: 'mg', EXPORT: 'ex', IMPORT: 'im', REPORT: 'rp', ADMIN: 'ad', APPROVE: 'ap' };

        let permissionName = '';

        if (moduleCode && processCode && suffix) {
            const process = processCode === moduleCode + '_GEN' ? 'gen' : processCode.toLowerCase();
            permissionName = moduleCode.toLowerCase() + '.' + process + '.' + (short[suffix] || suffix.toLowerCase());
        }

        $('#permission_preview').val(permissionName);
        $('#permission_name').val(permissionName);
    }

    $('#process_code').on('change', generatePermissionName);
    $('#permission_suffix').on('keyup', generatePermissionName);

    $(document).ready(function () {
        generatePermissionName();
    });
</script>
@endpush