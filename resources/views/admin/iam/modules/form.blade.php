@extends(backpack_view('blank'))

@section('title', $title ?? 'Module Form')

@section('content')

    <div class="container-fluid">
        <x-ui.page-header :title="isset($module) ? 'Edit Module Information' : 'Add New Module'" pretitle="Access control · Modules" :pretitle-url="route('iam.module.index')" />

        <div class="row">

            <div class="col-12">

                <div class="card">

                    <div class="card-header"><h3 class="card-title">Details</h3></div>

                    <div class="card-body">

                        <form method="POST" action="{{ isset($module) ? backpack_url('iam/module/' . $module->id) : backpack_url('iam/module') }}">

                            @csrf
                            @if(isset($module))
                                @method('PUT')
                            @endif

                            <div class="row">

                                <div class="col-md-4 mb-3">
                                    <label for="f-code">
                                        Module Code
                                        <span class="text-danger">*</span>
                                    </label>
                                    <input id="f-code" type="text" name="code" class="form-control text-uppercase"
                                        value="{{ old('code', $module->code ?? '') }}" maxlength="50" required>
                                </div>

                                <div class="col-md-4 mb-3">
                                    <label for="f-name">
                                        Module Name
                                        <span class="text-danger">*</span>
                                    </label>
                                    <input id="f-name" type="text" name="name" class="form-control"
                                        value="{{ old('name', $module->name ?? '') }}" required>
                                </div>

                                <div class="col-md-4 mb-3">
                                    <label class="form-label" for="moduleStatus">
                                        Is Active?
                                    </label>
                                    <div class="form-check form-switch">
                                        <input type="hidden" name="is_active" value="0">
                                        <input type="checkbox" id="moduleStatus" name="is_active" value="1"
                                            class="form-check-input" {{ old('is_active', $module->is_active ?? true) ? 'checked' : '' }}>
                                    </div>
                                </div>

                                <div class="col-md-12 mb-3">
                                    <label for="f-description">
                                        Description
                                    </label>
                                    <textarea id="f-description" name="description" class="form-control"
                                        rows="4">{{ old('description', $module->description ?? '') }}</textarea>
                                </div>

                            </div>

                            <div class="mt-4">
                                <button type="submit" class="btn btn-success btn-lg px-5">
                                    <i class="la la-save"></i>
                                    {{ isset($module) ? 'Update Module' : 'Create Module' }}
                                </button>
                                <a href="{{ backpack_url('iam/module') }}" class="btn btn-secondary btn-lg">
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

        const activeProcesses = @json($activeProcesses ?? []);

        $('#moduleStatus').on('change', function () {

            if ($(this).is(':checked')) {
                return;
            }

            if (activeProcesses.length === 0) {
                return;
            }

            let displayProcesses = activeProcesses.slice(0, 5);
            let html = '<ul class="text-start">';

            displayProcesses.forEach(function (item) {
                html += '<li>' + item + '</li>';
            });

            if (activeProcesses.length > 5) {
                html += '<li><strong>+' + (activeProcesses.length - 5) + ' more...</strong></li>';
            }

            html += '</ul>';

            Swal.fire({
                icon: 'warning',
                title: 'Cannot Deactivate Module',
                html: `
                    <p>
                        Please deactivate the following active
                        Processes first:
                    </p>
                    ${html}
                `,
                confirmButtonText: 'OK'
            });

            $(this).prop('checked', true);
        });

    </script>

@endpush