@extends(backpack_view('blank'))

@section('title', $title ?? 'Process Form')

@section('content')

<div class="container-fluid">
    <x-ui.page-header :title="isset($process) ? 'Edit Process Information' : 'Add New Process'" pretitle="Access control · Processes" :pretitle-url="route('iam.process.index')" />
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header"><h3 class="card-title">Details</h3></div>

                <div class="card-body">

                    @if ($errors->any())
                        <div class="alert alert-danger">
                            <ul class="mb-0">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    
                    <form method="POST" action="{{ isset($process) ? backpack_url('iam/process/' . $process->id) : backpack_url('iam/process') }}">
                        @csrf
                        @if(isset($process))
                            @method('PUT')
                        @endif

                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label for="f-module_code">
                                    Module
                                    <span class="text-danger">*</span>
                                </label>
                                <select id="f-module_code" name="module_code" class="form-control form-select" required>
                                    <option value="">Select Module</option>
                                    
                                    <?php foreach($modules as $module): ?>
                                        <option value="{{ $module->code }}" {{ old('module_code', $process->module_code ?? '') == $module->code ? 'selected' : '' }}>
                                            {{ $module->name }}
                                        </option>
                                    <?php endforeach; ?>
                                    
                                </select>
                            </div>

                            <div class="col-md-4 mb-3">
                                <label for="f-code">
                                    Process Code
                                    <span class="text-danger">*</span>
                                </label>
                                <input id="f-code" type="text" name="code" class="form-control text-uppercase"
                                    value="{{ old('code', $process->code ?? '') }}" maxlength="50" required>
                            </div>

                            <div class="col-md-4 mb-3">
                                <label for="f-name">
                                    Process Name
                                    <span class="text-danger">*</span>
                                </label>
                                <input id="f-name" type="text" name="name" class="form-control"
                                    value="{{ old('name', $process->name ?? '') }}" required>
                            </div>

                            <div class="col-md-12 mb-3">
                                <label for="f-description">
                                    Description
                                </label>
                                <textarea id="f-description" name="description" class="form-control"
                                    rows="4">{{ old('description', $process->description ?? '') }}</textarea>
                            </div>

                            <div class="col-md-2 mb-3">
                                <label class="form-label" for="processStatus">
                                    Is Active?
                                </label>
                                <div class="form-check form-switch">
                                    <input type="hidden" name="is_active" value="0">
                                    <input type="checkbox" id="processStatus" name="is_active" value="1"
                                        class="form-check-input" {{ old('is_active', $process->is_active ?? true) ? 'checked' : '' }}>
                                </div>
                            </div>
                        </div>

                        <div class="mt-4">
                            <button type="submit" class="btn btn-success btn-lg px-5">
                                <i class="la la-save"></i>
                                {{ isset($process) ? 'Update Process' : 'Create Process' }}
                            </button>
                            <a href="{{ backpack_url('iam/process') }}" class="btn btn-secondary btn-lg">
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
@basset('https://cdn.jsdelivr.net/npm/sweetalert2@11.14.5/dist/sweetalert2.all.min.js')
<script>
    const activePermissions = @json($activePermissions ?? []);

    $('#processStatus').on('change', function () {

        if ($(this).is(':checked')) {
            return;
        }

        if (activePermissions.length === 0) {
            return;
        }

        let displayPermissions = activePermissions.slice(0, 5);
        let html = '<ul class="text-start">';

        displayPermissions.forEach(function(item) {
            html += '<li>' + item + '</li>';
        });

        if (activePermissions.length > 5) {
            html += '<li><strong>+' + (activePermissions.length - 5) + ' more...</strong></li>';
        }

        html += '</ul>';

        Swal.fire({
            icon: 'warning',
            title: 'Cannot Deactivate Process',
            html: `
                <p>
                    Please remove or reassign the following
                    Permissions first:
                </p>
                ${html}
            `,
            confirmButtonText: 'OK'
        });

        $(this).prop('checked', true);
    });
</script>
@endpush